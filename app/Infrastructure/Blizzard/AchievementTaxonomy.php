<?php

declare(strict_types=1);

namespace App\Infrastructure\Blizzard;

use App\Infrastructure\Blizzard\Responses\AchievementCategoryDocument;

/**
 * Le rangement des hauts faits, déduit de la hiérarchie des catégories.
 *
 * Un haut fait porte le nom de sa catégorie racine. Listé sous deux catégories, il suit celle
 * qui le rattache à une extension, sinon la plus petite. L'extension lue ici ne sert qu'à cet
 * arbitrage : celle qu'on écrit vient des preuves versionnées.
 *
 * @phpstan-type Candidate array{placement: AchievementPlacement, namesExpansion: bool, categoryId: int}
 */
final readonly class AchievementTaxonomy
{
    /**
     * @param  list<AchievementPlacement>  $placements
     */
    private function __construct(private array $placements) {}

    /**
     * @param  list<AchievementCategoryDocument>  $categories
     */
    public static function fromCategories(array $categories): self
    {
        $byId = [];
        foreach ($categories as $category) {
            $byId[$category->id] = $category;
        }

        /** @var array<int, Candidate> $kept */
        $kept = [];

        foreach ($categories as $category) {
            $chain = self::chainToRoot($byId, $category);
            $root = $chain[count($chain) - 1];
            $namesExpansion = self::namesExpansion($chain);

            foreach ($category->achievements as $achievementId => $name) {
                $candidate = [
                    'placement' => new AchievementPlacement($achievementId, $name, $root->name, $root->id),
                    'namesExpansion' => $namesExpansion,
                    'categoryId' => $category->id,
                ];

                if (! isset($kept[$achievementId]) || self::wins($candidate, $kept[$achievementId])) {
                    $kept[$achievementId] = $candidate;
                }
            }
        }

        ksort($kept);

        return new self(array_column($kept, 'placement'));
    }

    /**
     * @return list<AchievementPlacement>
     */
    public function placements(): array
    {
        return $this->placements;
    }

    /**
     * La catégorie, ses ancêtres, puis la racine. Le parcours s'arrête sur un parent
     * inconnu comme sur un cycle : une hiérarchie incohérente ne doit pas suspendre
     * un import.
     *
     * @param  array<int, AchievementCategoryDocument>  $byId
     * @return non-empty-list<AchievementCategoryDocument>
     */
    private static function chainToRoot(array $byId, AchievementCategoryDocument $achievementCategoryDocument): array
    {
        $chain = [$achievementCategoryDocument];
        $seen = [$achievementCategoryDocument->id => true];
        $current = $achievementCategoryDocument;

        while ($current->parentId !== null && isset($byId[$current->parentId]) && ! isset($seen[$current->parentId])) {
            $current = $byId[$current->parentId];
            $seen[$current->id] = true;
            $chain[] = $current;
        }

        return $chain;
    }

    /**
     * La racine est exclue : aucune ne porte de nom d'extension, et la faire concourir
     * n'ajouterait que des faux positifs.
     *
     * @param  non-empty-list<AchievementCategoryDocument>  $chain
     */
    private static function namesExpansion(array $chain): bool
    {
        return array_any(
            array_slice($chain, 0, -1),
            static fn (AchievementCategoryDocument $achievementCategoryDocument): bool => ExpansionTierMatcher::match($achievementCategoryDocument->name) !== null,
        );
    }

    /**
     * Ordre total, indépendant de l'ordre de parcours : un haut fait listé sous deux
     * catégories doit être rangé au même endroit d'un import à l'autre.
     *
     * @param  Candidate  $candidate
     * @param  Candidate  $incumbent
     */
    private static function wins(array $candidate, array $incumbent): bool
    {
        if ($candidate['namesExpansion'] !== $incumbent['namesExpansion']) {
            return $candidate['namesExpansion'];
        }

        return $candidate['categoryId'] < $incumbent['categoryId'];
    }
}
