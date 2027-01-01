<?php

declare(strict_types=1);

namespace App\Infrastructure\Blizzard\Importers;

use App\Application\Expansion\ImportExpansionPolicy;
use App\Domain\ValueObjects\ClassifiedType;
use App\Infrastructure\Blizzard\BlizzardApiClient;
use App\Infrastructure\Blizzard\Concerns\ImportsFromBlizzardApi;
use App\Infrastructure\Blizzard\Concerns\WritesClassifiedElements;
use App\Infrastructure\Blizzard\ExpansionTierMatcher;
use App\Infrastructure\Blizzard\Responses\ResponsePayload;
use App\Infrastructure\Expansion\CatalogueEvidence;
use App\Infrastructure\Expansion\ExpansionEvidenceStore;
use App\Models\WowProfession;
use App\Models\WowRecipe;
use Illuminate\Support\Collection;

/**
 * Importe métiers et recettes depuis l'API officielle Blizzard (Profession API).
 *
 * Pipeline : index des métiers → détail par métier (type, skill tiers) → détail
 * par tier (catégories → recettes, id = SkillLineAbility, noms FR). Le nom d'un tier
 * ne range que les niveaux maximaux : l'extension d'une recette vient des preuves.
 */
final readonly class ProfessionImporter
{
    use ImportsFromBlizzardApi;
    use WritesClassifiedElements;

    // @pest-mutate-ignore
    private const string TYPE_PRIMARY = 'PRIMARY';

    // @pest-mutate-ignore
    private const string TYPE_SECONDARY = 'SECONDARY';

    // @pest-mutate-ignore
    private const int DEACTIVATION_CHUNK = 1000;

    public function __construct(
        BlizzardApiClient $blizzardApiClient,
        private ExpansionEvidenceStore $expansionEvidenceStore,
        private ImportExpansionPolicy $importExpansionPolicy,
    ) {
        $this->blizzardApiClient = $blizzardApiClient;
    }

    /**
     * @param  array<int, string>  $recipeFactionMap  [recipeId => 'Alliance'|'Horde']
     * @param  array<int, int>  $recipeSpellMap  [recipeId => spellId]
     */
    public function import(array $recipeFactionMap = [], array $recipeSpellMap = []): void
    {
        $catalogueEvidence = $this->expansionEvidenceStore->load()->evidence;

        $this->info('Fetching profession index from Blizzard API...');
        $this->info(sprintf('  Recipe faction map: %d entries', count($recipeFactionMap)));
        $this->info(sprintf('  Recipe spell map: %d entries', count($recipeSpellMap)));

        $index = $this->fetchWithRetry('data/wow/profession/index');
        if (! $index instanceof ResponsePayload) {
            $this->info('ERROR: Could not fetch profession index.');

            return;
        }

        ['professions' => $professions, 'unresolved' => $unresolved] = $this->fetchProfessions($index->objectList('professions'));
        if ($professions === []) {
            $this->info('ERROR: No primary/secondary professions found.');

            return;
        }

        $this->info(sprintf('Found %d professions. Fetching skill tiers...', count($professions)));

        ['recipes' => $recipes, 'incomplete' => $incomplete, 'skill_levels' => $skillLevels] = $this->fetchRecipes($professions, $recipeFactionMap, $recipeSpellMap);
        $this->info(sprintf('Built %d recipes.', count($recipes)));

        $this->saveProfessions($professions, $this->fetchEnglishIndexNames('data/wow/profession/index', 'professions'), $skillLevels, $incomplete);
        $this->deactivateProfessionsNotRetained(array_keys($professions), $unresolved);
        $this->saveRecipes($recipes, $catalogueEvidence);
        $this->deactivateRecipesNotReturned(array_column($recipes, 'id'), [...$unresolved, ...$incomplete]);

        $this->info(sprintf('Profession import complete: %d professions, %d recipes.', count($professions), count($recipes)));
    }

    /**
     * Détails des métiers retenus par `isTrackedProfession()`. Les identifiants dont
     * le détail n'a pas répondu sont rendus à part : leur absence ne prouve rien.
     *
     * @param  list<ResponsePayload>  $indexEntries
     * @return array{professions: array<int, array{id: int, name_fr: string, type: string, tiers: list<array{id: int, name: string}>}>, unresolved: list<int>}
     */
    private function fetchProfessions(array $indexEntries): array
    {
        $endpoints = [];
        foreach ($indexEntries as $indexEntry) {
            $id = $indexEntry->optionalInt('id') ?? 0;
            if ($id > 0) {
                $endpoints[$id] = 'data/wow/profession/'.$id;
            }
        }

        $details = $this->fetchBatchAsync($endpoints);

        $professions = [];
        $unresolved = [];
        foreach ($details as $id => $detail) {
            if ($detail === null) {
                $unresolved[] = (int) $id;

                continue;
            }

            $typeValue = strtoupper($detail->optionalObject('type')?->optionalString('type') ?? '');
            $name = trim($detail->lenientString('name') ?? '');
            if ($name === '') {
                continue;
            }

            $tiers = [];
            foreach ($detail->objectList('skill_tiers') as $rawTier) {
                $tierId = $rawTier->optionalInt('id') ?? 0;
                if ($tierId > 0) {
                    $tiers[] = ['id' => $tierId, 'name' => trim($rawTier->optionalString('name') ?? '')];
                }
            }

            if (! $this->isTrackedProfession($typeValue, $tiers)) {
                continue;
            }

            $professions[(int) $id] = [
                'id' => (int) $id,
                'name_fr' => $name,
                'type' => strtolower($typeValue),
                'tiers' => $tiers,
            ];
        }

        return ['professions' => $professions, 'unresolved' => $unresolved];
    }

    /**
     * Blizzard type PRIMARY des artisanats annexes (Suture abominable, Préparation de
     * teinture…) que l'API laisse sans palier, donc sans recette ni progression. Un
     * métier secondaire reste suivi sans palier : l'Archéologie n'en a pas.
     *
     * @param  list<array{id: int, name: string}>  $tiers
     */
    private function isTrackedProfession(string $type, array $tiers): bool
    {
        return match ($type) {
            self::TYPE_SECONDARY => true,
            self::TYPE_PRIMARY => $tiers !== [],
            default => false,
        };
    }

    /**
     * Recettes par tier : catégories → recettes.
     * Un métier dont un palier n'a pas répondu est rendu dans `incomplete`. Le niveau
     * maximal de chaque palier est relevé par extension, sans les paliers non reconnus.
     *
     * @param  array<int, array{id: int, name_fr: string, type: string, tiers: list<array{id: int, name: string}>}>  $professions
     * @param  array<int, string>  $recipeFactionMap
     * @param  array<int, int>  $recipeSpellMap
     * @return array{recipes: list<array{id: int, name_fr: string, name_en: string|null, profession_id: int, category_name: string, category_name_en: string|null, faction: string|null, wowhead_spell_id: int|null, is_active: bool}>, incomplete: list<int>, skill_levels: array<int, array<int, int>>}
     */
    private function fetchRecipes(array $professions, array $recipeFactionMap, array $recipeSpellMap): array
    {
        $endpoints = [];
        $tierMeta = [];
        foreach ($professions as $profession) {
            foreach ($profession['tiers'] as $tier) {
                $key = $profession['id'].'-'.$tier['id'];
                $endpoints[$key] = sprintf('data/wow/profession/%d/skill-tier/%d', $profession['id'], $tier['id']);
                $tierMeta[$key] = [
                    'profession_id' => $profession['id'],
                    'matched_expansion_id' => ExpansionTierMatcher::match($tier['name']),
                ];
            }
        }

        $tierDetails = $this->fetchBatchAsync($endpoints);
        $englishTierDetails = $this->fetchBatchAsync($endpoints, query: self::ENGLISH_QUERY);
        $englishRecipeNames = $this->englishRecipeNames($englishTierDetails);
        $englishRecipeCategories = $this->englishRecipeCategories($englishTierDetails);

        $recipes = [];
        $incomplete = [];
        $skillLevels = [];
        foreach ($tierDetails as $key => $tierDetail) {
            if (! isset($tierMeta[$key])) {
                continue;
            }

            $meta = $tierMeta[$key];

            if ($tierDetail === null) {
                $incomplete[$meta['profession_id']] = $meta['profession_id'];

                continue;
            }

            $maximumSkillLevel = $tierDetail->optionalInt('maximum_skill_level');
            if ($meta['matched_expansion_id'] !== null && $maximumSkillLevel !== null) {
                $skillLevels[$meta['profession_id']][$meta['matched_expansion_id']] = $maximumSkillLevel;
            }

            foreach ($tierDetail->objectList('categories') as $category) {
                $categoryName = trim($category->optionalString('name') ?? '');
                foreach ($category->objectList('recipes') as $recipe) {
                    $recipeId = $recipe->optionalInt('id') ?? 0;
                    $recipeName = trim($recipe->optionalString('name') ?? '');
                    if ($recipeId <= 0) {
                        continue;
                    }

                    if ($recipeName === '') {
                        continue;
                    }

                    $recipes[$recipeId] = [
                        'id' => $recipeId,
                        'name_fr' => $recipeName,
                        'name_en' => $englishRecipeNames[$recipeId] ?? null,
                        'profession_id' => $meta['profession_id'],
                        'category_name' => $categoryName,
                        'category_name_en' => $englishRecipeCategories[$recipeId] ?? null,
                        'faction' => $recipeFactionMap[$recipeId] ?? null,
                        'wowhead_spell_id' => $recipeSpellMap[$recipeId] ?? null,
                        'is_active' => true,
                    ];
                }
            }
        }

        return ['recipes' => array_values($recipes), 'incomplete' => array_values($incomplete), 'skill_levels' => $skillLevels];
    }

    /**
     * Noms anglais des recettes, lus dans les paliers demandés en anglais. Un palier qui n'a
     * pas répondu laisse à ses recettes le nom anglais déjà stocké.
     *
     * @param  array<int|string, ResponsePayload|null>  $englishTierDetails
     * @return array<int, string>
     */
    private function englishRecipeNames(array $englishTierDetails): array
    {
        $names = [];
        foreach (array_filter($englishTierDetails) as $tierDetail) {
            foreach ($tierDetail->objectList('categories') as $category) {
                foreach ($category->objectList('recipes') as $recipe) {
                    $recipeId = $recipe->optionalInt('id') ?? 0;
                    $recipeName = trim($recipe->optionalString('name') ?? '');
                    if ($recipeId > 0 && $recipeName !== '') {
                        $names[$recipeId] = $recipeName;
                    }
                }
            }
        }

        return $names;
    }

    /**
     * Catégorie anglaise de chaque recette, lue dans les mêmes paliers anglais que ses noms.
     *
     * @param  array<int|string, ResponsePayload|null>  $englishTierDetails
     * @return array<int, string>
     */
    private function englishRecipeCategories(array $englishTierDetails): array
    {
        $categories = [];
        foreach (array_filter($englishTierDetails) as $tierDetail) {
            foreach ($tierDetail->objectList('categories') as $category) {
                $categoryName = trim($category->optionalString('name') ?? '');
                foreach ($category->objectList('recipes') as $recipe) {
                    $recipeId = $recipe->optionalInt('id') ?? 0;
                    if ($recipeId > 0 && $categoryName !== '') {
                        $categories[$recipeId] = $categoryName;
                    }
                }
            }
        }

        return $categories;
    }

    /**
     * @param  array<int, array{id: int, name_fr: string, type: string, tiers: list<array{id: int, name: string}>}>  $professions
     * @param  array<int, string>  $englishNames
     * @param  array<int, array<int, int>>  $skillLevels
     * @param  list<int>  $incomplete
     */
    private function saveProfessions(array $professions, array $englishNames, array $skillLevels, array $incomplete): void
    {
        /** @var Collection<int, WowProfession> $stored */
        $stored = WowProfession::query()
            ->whereIn('id', array_column($professions, 'id'))
            ->get()
            ->keyBy('id');

        $rows = [];

        foreach ($professions as $profession) {
            /** @var WowProfession|null $existing */
            $existing = $stored->get($profession['id']);

            // A tier that failed to answer keeps the ceiling already known for its expansion.
            $knownLevels = in_array($profession['id'], $incomplete, true) ? ($existing->max_skill_levels ?? []) : [];
            $maxSkillLevels = $this->sortedByExpansion(array_replace($knownLevels, $skillLevels[$profession['id']] ?? []));
            $nameEn = $englishNames[$profession['id']] ?? $existing?->name_en;

            if ($existing instanceof WowProfession
                && $existing->name_fr === $profession['name_fr']
                && $existing->name_en === $nameEn
                && $existing->type === $profession['type']
                && $this->sortedByExpansion($existing->max_skill_levels ?? []) === $maxSkillLevels
                && $existing->is_active) {
                continue;
            }

            $rows[] = [
                'id' => $profession['id'],
                'name_fr' => $profession['name_fr'],
                'name_en' => $nameEn,
                'type' => $profession['type'],
                'max_skill_levels' => json_encode($maxSkillLevels, JSON_THROW_ON_ERROR),
                'is_active' => true,
            ];
        }

        if ($rows !== []) {
            WowProfession::query()->upsert(
                $rows,
                uniqueBy: ['id'],
                update: ['name_fr', 'name_en', 'type', 'max_skill_levels', 'is_active'],
            );
        }

        $this->info(sprintf('%d professions, %d written.', count($professions), count($rows)));
    }

    /**
     * @param  array<int, int>  $levels
     * @return array<int, int>
     */
    private function sortedByExpansion(array $levels): array
    {
        ksort($levels);

        return $levels;
    }

    /**
     * @param  list<int>  $retainedIds
     * @param  list<int>  $unresolvedIds
     */
    private function deactivateProfessionsNotRetained(array $retainedIds, array $unresolvedIds): void
    {
        /** @var list<int> $staleIds */
        $staleIds = WowProfession::query()
            ->where('is_active', true)
            ->whereNotIn('id', [...$retainedIds, ...$unresolvedIds])
            ->pluck('id')
            ->all();

        if ($staleIds !== []) {
            WowProfession::query()->whereIn('id', $staleIds)->update(['is_active' => false]);
        }

        $this->info(sprintf('%d professions deactivated.', count($staleIds)));
    }

    /**
     * `wowhead_spell_id` n'est pas exposé par l'API : il vient du socle
     * (`SkillLineAbility.Spell`). Une recette que le socle ne connaît pas encore garde
     * la valeur déjà en base.
     *
     * @param  list<array{id: int, name_fr: string, name_en: string|null, profession_id: int, category_name: string, category_name_en: string|null, faction: string|null, wowhead_spell_id: int|null, is_active: bool}>  $recipes
     */
    private function saveRecipes(array $recipes, CatalogueEvidence $catalogueEvidence): void
    {
        $written = 0;

        foreach (array_chunk($recipes, 500) as $chunk) {
            /** @var Collection<int, WowRecipe> $stored */
            $stored = WowRecipe::query()
                ->whereIn('id', array_column($chunk, 'id'))
                ->get()
                ->keyBy('id');

            $elements = [];

            foreach ($chunk as $recipe) {
                /** @var WowRecipe|null $existing */
                $existing = $stored->get($recipe['id']);

                // Même raison que pour les quêtes : `tagMirrorRecipeFactions()` déduit
                // une faction que la carte de référence ne porte pas, et l'écraser par
                // un nul à chaque passe lui ferait refaire son travail.
                $recipe['faction'] ??= $existing?->faction;
                $recipe['wowhead_spell_id'] ??= $existing?->wowhead_spell_id;
                $recipe['name_en'] ??= $existing?->name_en;
                $recipe['category_name_en'] ??= $existing?->category_name_en;

                $importedExpansion = $this->importExpansionPolicy->decide(ClassifiedType::Recipe, $recipe['id'], $existing, $catalogueEvidence);

                if (! $importedExpansion->isClassified && $existing instanceof WowRecipe && $this->isRecipeUnchanged($existing, $recipe)) {
                    continue;
                }

                $elements[] = ['data' => $recipe, 'expansion' => $importedExpansion];
            }

            if ($elements === []) {
                continue;
            }

            $this->writeElements(
                WowRecipe::class,
                $elements,
                ['name_fr', 'name_en', 'profession_id', 'category_name', 'category_name_en', 'faction', 'wowhead_spell_id', 'is_active'],
            );

            $written += count($elements);
        }

        $this->info(sprintf('  %d recipes written.', $written));
    }

    /**
     * Les recettes héritées d'une source antérieure à l'API ne disparaissent qu'ainsi.
     * Un métier dont un appel a échoué est épargné : son lot est partiel.
     *
     * @param  list<int>  $returnedIds
     * @param  list<int>  $uncertainProfessionIds
     */
    private function deactivateRecipesNotReturned(array $returnedIds, array $uncertainProfessionIds): void
    {
        $returned = array_flip($returnedIds);

        /** @var list<int> $staleIds */
        $staleIds = WowRecipe::query()
            ->where('is_active', true)
            ->whereNotIn('profession_id', $uncertainProfessionIds)
            ->pluck('id')
            ->reject(fn (int $id): bool => isset($returned[$id]))
            ->values()
            ->all();

        foreach (array_chunk($staleIds, self::DEACTIVATION_CHUNK) as $chunk) {
            WowRecipe::query()->whereIn('id', $chunk)->update(['is_active' => false]);
        }

        $this->info(sprintf('  %d recipes deactivated.', count($staleIds)));
    }

    /**
     * @param  array{id: int, name_fr: string, name_en: string|null, profession_id: int, category_name: string, category_name_en: string|null, faction: string|null, wowhead_spell_id: int|null, is_active: bool}  $recipe
     */
    private function isRecipeUnchanged(WowRecipe $wowRecipe, array $recipe): bool
    {
        return $wowRecipe->name_fr === $recipe['name_fr']
            && $wowRecipe->name_en === $recipe['name_en']
            && $wowRecipe->profession_id === $recipe['profession_id']
            && $wowRecipe->category_name === $recipe['category_name']
            && $wowRecipe->category_name_en === $recipe['category_name_en']
            && $wowRecipe->faction === $recipe['faction']
            && $wowRecipe->wowhead_spell_id === $recipe['wowhead_spell_id']
            && $wowRecipe->is_active === $recipe['is_active'];
    }

    public function tagMirrorRecipeFactions(): void
    {
        $this->info('Tagging mirror recipe pairs...');

        /** @var array<string, list<array{id: int, faction: string|null}>> $groups */
        $groups = [];
        foreach (WowRecipe::query()->where('is_active', true)->lazy() as $lazyCollection) {
            $key = $lazyCollection->name_fr.'|||'.$lazyCollection->profession_id.'|||'.$lazyCollection->expansion_id;
            $groups[$key][] = ['id' => $lazyCollection->id, 'faction' => $lazyCollection->faction];
        }

        $tagged = 0;
        foreach ($groups as $group) {
            if (count($group) !== 2) {
                continue;
            }

            $tagged += $this->tagMirrorPair($group[0], $group[1]);
        }

        $this->info(sprintf('Mirror recipe tagging complete: %d tagged.', $tagged));
    }

    /**
     * @param  array{id: int, faction: string|null}  $a
     * @param  array{id: int, faction: string|null}  $b
     */
    private function tagMirrorPair(array $a, array $b): int
    {
        if ($a['faction'] !== null && $b['faction'] === null) {
            $opposite = $a['faction'] === 'Alliance' ? 'Horde' : 'Alliance';
            WowRecipe::query()->where('id', $b['id'])->update(['faction' => $opposite]);

            return 1;
        }

        if ($b['faction'] !== null && $a['faction'] === null) {
            $opposite = $b['faction'] === 'Alliance' ? 'Horde' : 'Alliance';
            WowRecipe::query()->where('id', $a['id'])->update(['faction' => $opposite]);

            return 1;
        }

        return 0;
    }
}
