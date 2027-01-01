<?php

declare(strict_types=1);

namespace App\Infrastructure\Blizzard\Importers;

use App\Application\Expansion\ImportExpansionPolicy;
use App\Domain\ValueObjects\ClassifiedType;
use App\Infrastructure\Blizzard\AchievementCategorySweep;
use App\Infrastructure\Blizzard\AchievementPlacement;
use App\Infrastructure\Blizzard\AchievementTaxonomy;
use App\Infrastructure\Blizzard\BlizzardApiClient;
use App\Infrastructure\Blizzard\Concerns\ImportsFromBlizzardApi;
use App\Infrastructure\Blizzard\Concerns\WritesClassifiedElements;
use App\Infrastructure\Blizzard\MediaSearchSweep;
use App\Infrastructure\Blizzard\MediaSearchTag;
use App\Infrastructure\Blizzard\Responses\AchievementDocument;
use App\Infrastructure\Blizzard\SearchIdWindow;
use App\Infrastructure\Expansion\CatalogueEvidence;
use App\Infrastructure\Expansion\ExpansionEvidenceStore;
use App\Models\WowAchievement;
use Illuminate\Database\Eloquent\Collection;

/**
 * Catalogue des hauts faits, tiré de l'API officielle. L'extension seule vient des preuves.
 *
 * Trois sources, chacune pour ce qu'elle seule porte : la hiérarchie des catégories tranche
 * l'existence, le nom et la catégorie ; le détail d'un haut fait donne ses points et sa
 * faction ; le balayage des media donne son icône.
 *
 * La hiérarchie est obligatoire, le reste ne l'est pas. Une catégorie manquante ferait
 * disparaître du lot des hauts faits que le balayage des lignes périmées supprimerait
 * ensuite : l'import s'interrompt. Un détail ou un media manquant, en revanche, laisse la
 * ligne existante avec les points, la faction et l'icône qu'elle avait.
 *
 * @phpstan-import-type ImportedElement from WritesClassifiedElements
 */
final readonly class AchievementImporter
{
    use ImportsFromBlizzardApi;
    use WritesClassifiedElements;

    private const string DETAIL_ENDPOINT = 'data/wow/achievement/';

    private const string INDEX_ENDPOINT = 'data/wow/achievement/index';

    private const string CATEGORY_INDEX_ENDPOINT = 'data/wow/achievement-category/index';

    /** Les détails sont petits, mais huit mille corps décodés gardés ensemble ne le sont pas. */
    private const int DETAIL_BATCH = 1000;

    private const int MEDIA_WINDOW_BATCH = 10;

    private const int SAVE_CHUNK = 500;

    public function __construct(
        BlizzardApiClient $blizzardApiClient,
        private AchievementCategorySweep $achievementCategorySweep,
        private MediaSearchSweep $mediaSearchSweep,
        private ExpansionEvidenceStore $expansionEvidenceStore,
        private ImportExpansionPolicy $importExpansionPolicy,
    ) {
        $this->blizzardApiClient = $blizzardApiClient;
    }

    public function import(): void
    {
        $catalogueEvidence = $this->expansionEvidenceStore->load()->evidence;

        $achievementTaxonomy = $this->achievementCategorySweep->fetchTaxonomy();
        if (! $achievementTaxonomy instanceof AchievementTaxonomy) {
            return;
        }

        $placements = $achievementTaxonomy->placements();
        if ($placements === []) {
            $this->info('  ERROR: the category hierarchy holds no achievement, aborting import (catalog left untouched).');

            return;
        }

        $elements = $this->buildElements(
            $placements,
            $this->fetchEnglishIndexNames(self::INDEX_ENDPOINT, 'achievements'),
            $this->fetchEnglishIndexNames(self::CATEGORY_INDEX_ENDPOINT, 'categories'),
            $this->fetchDetails($placements),
            $this->fetchIcons($placements),
            $catalogueEvidence,
        );

        $this->saveElements($elements, array_map(static fn (AchievementPlacement $achievementPlacement): int => $achievementPlacement->id, $placements));
        $this->info(sprintf('Achievement import complete: %d in catalog, %d written.', count($placements), count($elements)));
    }

    /**
     * Points et faction, les deux seuls champs que la hiérarchie ne porte pas.
     *
     * @param  list<AchievementPlacement>  $placements
     * @return array<int, AchievementDocument>
     */
    private function fetchDetails(array $placements): array
    {
        $this->info(sprintf('Fetching the detail of %d achievements...', count($placements)));

        $documents = [];
        $missing = 0;

        foreach (array_chunk($placements, self::DETAIL_BATCH) as $chunk) {
            $endpoints = [];
            foreach ($chunk as $placement) {
                $endpoints[$placement->id] = self::DETAIL_ENDPOINT.$placement->id;
            }

            foreach ($this->fetchBatchAsync($endpoints) as $id => $decoded) {
                if ($decoded === null) {
                    $missing++;

                    continue;
                }

                $documents[(int) $id] = AchievementDocument::fromPayload($decoded);
            }
        }

        if ($missing > 0) {
            $this->info(sprintf('  %d details unavailable: those rows keep the points and faction they had.', $missing));
        }

        return $documents;
    }

    /**
     * Icônes par fenêtres d'identifiants : un media de haut fait porte l'identifiant du
     * haut fait, ce qui évite un appel unitaire par ligne.
     *
     * @param  list<AchievementPlacement>  $placements
     * @return array<int, string>
     */
    private function fetchIcons(array $placements): array
    {
        $windows = [];
        foreach ($placements as $placement) {
            $windows[SearchIdWindow::holding($placement->id)] = true;
        }

        $windows = array_keys($windows);
        sort($windows);

        $this->info(sprintf('Sweeping %d media windows for achievement icons...', count($windows)));

        $icons = [];
        foreach (array_chunk($windows, self::MEDIA_WINDOW_BATCH) as $chunk) {
            foreach ($this->mediaSearchSweep->sweep($chunk, MediaSearchTag::Achievement) as $id => $mediaSearchDocument) {
                if ($mediaSearchDocument->iconUrl !== null) {
                    $icons[$id] = $mediaSearchDocument->iconUrl;
                }
            }
        }

        return $icons;
    }

    /**
     * Une ligne identique à celle déjà en base n'est pas réécrite : sans cela, chaque
     * passe toucherait les huit mille lignes et le mode incrémental ne voudrait plus rien
     * dire.
     *
     * @param  list<AchievementPlacement>  $placements
     * @param  array<int, string>  $englishNames
     * @param  array<int, string>  $englishCategoryNames
     * @param  array<int, AchievementDocument>  $details
     * @param  array<int, string>  $icons
     * @return list<ImportedElement>
     */
    private function buildElements(array $placements, array $englishNames, array $englishCategoryNames, array $details, array $icons, CatalogueEvidence $catalogueEvidence): array
    {
        /** @var Collection<int, WowAchievement> $stored */
        $stored = WowAchievement::query()->get()->keyBy('id');
        $elements = [];
        $unchanged = 0;

        foreach ($placements as $placement) {
            /** @var WowAchievement|null $existing */
            $existing = $stored->get($placement->id);
            $row = $this->achievementRow(
                $placement,
                $englishNames[$placement->id] ?? null,
                $englishCategoryNames[$placement->categoryId] ?? null,
                $details[$placement->id] ?? null,
                $icons[$placement->id] ?? null,
                $existing,
            );
            $importedExpansion = $this->importExpansionPolicy->decide(ClassifiedType::Achievement, $placement->id, $existing, $catalogueEvidence);

            if (! $importedExpansion->isClassified && $existing instanceof WowAchievement && $existing->only(array_keys($row)) === $row) {
                $unchanged++;

                continue;
            }

            $elements[] = ['data' => $row, 'expansion' => $importedExpansion];
        }

        if ($unchanged > 0) {
            $this->info(sprintf('  %d rows already up to date.', $unchanged));
        }

        return $elements;
    }

    /**
     * @return array{id: int, name_fr: string, name_en: string|null, category_name: string, category_name_en: string|null, icon_url: string|null, points: int, faction: string|null, is_active: bool}
     */
    private function achievementRow(
        AchievementPlacement $achievementPlacement,
        ?string $englishName,
        ?string $englishCategoryName,
        ?AchievementDocument $achievementDocument,
        ?string $iconUrl,
        ?WowAchievement $wowAchievement,
    ): array {
        return [
            'id' => $achievementPlacement->id,
            'name_fr' => $achievementPlacement->name,
            'name_en' => $englishName ?? $wowAchievement?->name_en,
            'category_name' => $achievementPlacement->categoryName,
            'category_name_en' => $englishCategoryName ?? $wowAchievement?->category_name_en,
            'icon_url' => $iconUrl ?? $wowAchievement?->icon_url,
            'points' => $achievementDocument instanceof AchievementDocument ? $achievementDocument->points : ($wowAchievement->points ?? 0),
            'faction' => $achievementDocument instanceof AchievementDocument ? $achievementDocument->faction : $wowAchievement?->faction,
            'is_active' => true,
        ];
    }

    /**
     * @param  list<ImportedElement>  $elements
     * @param  list<int>  $catalogIds
     */
    private function saveElements(array $elements, array $catalogIds): void
    {
        $this->info(sprintf('Saving %d achievements...', count($elements)));

        foreach (array_chunk($elements, self::SAVE_CHUNK) as $chunk) {
            $this->writeElements(
                WowAchievement::class,
                $chunk,
                ['name_fr', 'name_en', 'category_name', 'category_name_en', 'icon_url', 'points', 'faction', 'is_active'],
            );
        }

        $this->deleteRowsOutsideCatalog(WowAchievement::class, $catalogIds, 'achievements');
    }
}
