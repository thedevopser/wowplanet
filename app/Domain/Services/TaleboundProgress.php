<?php

declare(strict_types=1);

namespace App\Domain\Services;

use App\Domain\Exceptions\InvalidTaleboundCatalogueException;
use App\Domain\ValueObjects\TaleboundRewardKind;

/**
 * Where a character stands in the Talebound game mode, kind by kind: what it owns out of the
 * rewards of the mode, and what it still misses, both in the order of the catalogue.
 *
 * Possessions are given per kind; a kind whose possessions could not be read (null or absent)
 * is unavailable: its total is still known, but nothing is claimed owned or missing.
 *
 * @phpstan-type CatalogueEntry array{kind: TaleboundRewardKind, id: int}
 * @phpstan-type KindProgress array{kind: TaleboundRewardKind, available: bool, owned: int, total: int, owned_ids: list<int>, missing_ids: list<int>}
 */
final readonly class TaleboundProgress
{
    /**
     * @param  list<CatalogueEntry>  $catalogue
     * @param  array<string, list<int>|null>  $ownedByKind  owned ids keyed by the value of their kind
     * @return list<KindProgress>
     */
    public function assess(array $catalogue, array $ownedByKind): array
    {
        $idsByKind = $this->idsByKind($catalogue);

        return array_map(
            fn (TaleboundRewardKind $taleboundRewardKind): array => $this->kindProgress(
                $taleboundRewardKind,
                $idsByKind[$taleboundRewardKind->value] ?? [],
                $ownedByKind[$taleboundRewardKind->value] ?? null,
            ),
            TaleboundRewardKind::cases(),
        );
    }

    /**
     * @param  list<CatalogueEntry>  $catalogue
     * @return array<string, list<int>>
     */
    private function idsByKind(array $catalogue): array
    {
        $idsByKind = [];

        foreach ($catalogue as $entry) {
            $ids = $idsByKind[$entry['kind']->value] ?? [];
            if (in_array($entry['id'], $ids, true)) {
                throw InvalidTaleboundCatalogueException::duplicate($entry['kind'], $entry['id']);
            }

            $idsByKind[$entry['kind']->value] = [...$ids, $entry['id']];
        }

        return $idsByKind;
    }

    /**
     * @param  list<int>  $catalogueIds
     * @param  list<int>|null  $ownedIds
     * @return KindProgress
     */
    private function kindProgress(TaleboundRewardKind $taleboundRewardKind, array $catalogueIds, ?array $ownedIds): array
    {
        if ($ownedIds === null) {
            return $this->progress($taleboundRewardKind, false, count($catalogueIds), [], []);
        }

        $owned = array_values(array_intersect($catalogueIds, $ownedIds));
        $missing = array_values(array_diff($catalogueIds, $ownedIds));

        return $this->progress($taleboundRewardKind, true, count($catalogueIds), $owned, $missing);
    }

    /**
     * @param  list<int>  $ownedIds
     * @param  list<int>  $missingIds
     * @return KindProgress
     */
    private function progress(TaleboundRewardKind $taleboundRewardKind, bool $available, int $total, array $ownedIds, array $missingIds): array
    {
        return [
            'kind' => $taleboundRewardKind,
            'available' => $available,
            'owned' => count($ownedIds),
            'total' => $total,
            'owned_ids' => $ownedIds,
            'missing_ids' => $missingIds,
        ];
    }
}
