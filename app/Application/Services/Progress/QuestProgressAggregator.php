<?php

declare(strict_types=1);

namespace App\Application\Services\Progress;

use App\Domain\ValueObjects\ExpansionId;
use App\Http\Localization\AppLocale;
use App\Models\WowQuest;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * @phpstan-type QuestItem array{id: int, name: string, is_completed: bool}
 * @phpstan-type QuestZone array{name: string, total: int, completed: int, items: list<QuestItem>}
 * @phpstan-type QuestProgress array{total: int, completed: int, zones: list<QuestZone>}
 */
class QuestProgressAggregator
{
    /**
     * @param  list<int>  $completedQuestIds
     * @return array<int, QuestProgress>
     */
    public function aggregate(array $completedQuestIds, string $faction): array
    {
        $allQuests = $this->loadActiveQuests($faction);

        return $this->buildExpansionProgress($allQuests, $completedQuestIds);
    }

    /**
     * @return Collection<(int|string), Collection<int, WowQuest>>
     */
    private function loadActiveQuests(string $faction): Collection
    {
        return WowQuest::query() // @phpstan-ignore return.type
            ->where('is_active', true)
            ->where(fn (Builder $builder) => $builder->whereNull('faction')->orWhere('faction', $faction))
            ->get()
            ->groupBy('expansion_id');
    }

    /**
     * @param  Collection<(int|string), Collection<int, WowQuest>>  $questsByExpansion
     * @param  list<int>  $completedQuestIds
     * @return array<int, QuestProgress>
     */
    private function buildExpansionProgress(Collection $questsByExpansion, array $completedQuestIds): array
    {
        $results = [];

        foreach (array_keys(ExpansionId::allSlugs()) as $expansionId) {
            /** @var Collection<int, WowQuest> $expansionQuests */
            $expansionQuests = $questsByExpansion->get($expansionId, new Collection);
            $zoneProgress = $this->buildZoneProgress($expansionQuests, $completedQuestIds);

            $results[$expansionId] = [
                'total' => array_sum(array_column($zoneProgress, 'total')),
                'completed' => array_sum(array_column($zoneProgress, 'completed')),
                'zones' => $zoneProgress,
            ];
        }

        return $results;
    }

    /**
     * @param  Collection<int, WowQuest>  $expansionQuests
     * @param  list<int>  $completedQuestIds
     * @return list<QuestZone>
     */
    private function buildZoneProgress(Collection $expansionQuests, array $completedQuestIds): array
    {
        $zoneProgress = [];
        /** @var Collection<string, Collection<int, WowQuest>> $questsByZone */
        $questsByZone = $expansionQuests->groupBy('zone_name');

        foreach ($questsByZone as $zoneName => $zoneQuests) {
            if (empty($zoneName)) {
                continue;
            }

            $zoneProgress[] = $this->buildSingleZoneProgress((string) $zoneName, $zoneQuests, $completedQuestIds);
        }

        return $zoneProgress;
    }

    /**
     * @param  Collection<int, WowQuest>  $zoneQuests
     * @param  list<int>  $completedQuestIds
     * @return QuestZone
     */
    private function buildSingleZoneProgress(string $zoneName, Collection $zoneQuests, array $completedQuestIds): array
    {
        $items = [];
        $completedCount = 0;

        foreach ($zoneQuests as $zoneQuest) {
            $isCompleted = in_array($zoneQuest->id, $completedQuestIds);
            $items[] = [
                'id' => $zoneQuest->id,
                'name' => AppLocale::current()->pick($zoneQuest->name_fr, $zoneQuest->name_en),
                'is_completed' => $isCompleted,
            ];
            if ($isCompleted) {
                $completedCount++;
            }
        }

        return [
            'name' => AppLocale::current()->pick($zoneName, $zoneQuests->first()?->zone_name_en),
            'total' => count($items),
            'completed' => $completedCount,
            'items' => $items,
        ];
    }
}
