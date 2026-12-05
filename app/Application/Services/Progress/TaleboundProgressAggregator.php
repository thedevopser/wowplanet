<?php

declare(strict_types=1);

namespace App\Application\Services\Progress;

use App\Domain\Services\TaleboundProgress;
use App\Domain\ValueObjects\TaleboundRewardKind;
use App\Http\Localization\AppLocale;
use App\Models\WowAchievement;
use App\Models\WowMount;
use App\Models\WowPet;
use App\Models\WowTaleboundReward;

/**
 * The Talebound block of the account, ready to show: for each kind of reward, what the account
 * owns of the mode's catalogue, item by item in the language of the page, and the achievements
 * of the mode's category. Every possession may be unknown (null), when the call that reads it
 * failed: its kind, or the achievements, are then unavailable rather than shown as empty.
 *
 * `wowhead` is the Wowhead path of an item, the way Wowhead knows it: a mount by its spell,
 * a pet by its creature, a toy by its item, a title by the achievement that gives it. It is
 * null when the catalogue misses that identifier, the page then falls back on a search.
 *
 * @phpstan-import-type KindProgress from TaleboundProgress
 *
 * @phpstan-type TaleboundItem array{id: int, name: string, icon_url: string|null, wowhead: string|null, is_completed: bool|null}
 * @phpstan-type TaleboundKind array{kind: string, available: bool, owned: int, total: int, items: list<TaleboundItem>}
 * @phpstan-type TaleboundAchievement array{id: int, name: string, icon_url: string|null, is_completed: bool|null}
 * @phpstan-type TaleboundAchievements array{available: bool, completed: int, total: int, items: list<TaleboundAchievement>}
 * @phpstan-type TaleboundBlock array{kinds: list<TaleboundKind>, achievements: TaleboundAchievements}
 */
final readonly class TaleboundProgressAggregator
{
    /** The English name of the achievement category of the game mode, the same in every locale of the API. */
    private const string ACHIEVEMENT_CATEGORY = 'Talebound';

    public function __construct(private TaleboundProgress $taleboundProgress) {}

    /**
     * @param  list<int>|null  $mountIds
     * @param  list<int>|null  $petSpeciesIds
     * @param  list<int>|null  $toyIds
     * @param  list<int>|null  $titleIds
     * @param  list<int>|null  $completedAchievementIds
     * @return TaleboundBlock
     */
    public function aggregate(?array $mountIds, ?array $petSpeciesIds, ?array $toyIds, ?array $titleIds, ?array $completedAchievementIds): array
    {
        $rewards = array_values(WowTaleboundReward::query()->orderBy('blizzard_id')->get()->all());

        $progress = $this->taleboundProgress->assess(
            array_map(static fn (WowTaleboundReward $wowTaleboundReward): array => ['kind' => $wowTaleboundReward->kind, 'id' => $wowTaleboundReward->blizzard_id], $rewards),
            [
                TaleboundRewardKind::Mount->value => $mountIds,
                TaleboundRewardKind::Pet->value => $petSpeciesIds,
                TaleboundRewardKind::Toy->value => $toyIds,
                TaleboundRewardKind::Title->value => $titleIds,
            ],
        );

        $wowheadPaths = $this->wowheadPaths($rewards);

        return [
            'kinds' => array_map(
                fn (array $kindProgress): array => $this->kind($kindProgress, $rewards, $wowheadPaths),
                $progress,
            ),
            'achievements' => $this->achievements($completedAchievementIds),
        ];
    }

    /**
     * @param  KindProgress  $kindProgress
     * @param  list<WowTaleboundReward>  $rewards
     * @param  array<string, string>  $wowheadPaths
     * @return TaleboundKind
     */
    private function kind(array $kindProgress, array $rewards, array $wowheadPaths): array
    {
        $locale = AppLocale::current();
        $items = [];

        foreach ($rewards as $reward) {
            if ($reward->kind !== $kindProgress['kind']) {
                continue;
            }

            $items[] = [
                'id' => $reward->blizzard_id,
                'name' => $locale->pick($reward->name_fr, $reward->name_en),
                'icon_url' => $reward->icon_url,
                'wowhead' => $wowheadPaths[$this->key($reward)] ?? null,
                'is_completed' => $kindProgress['available'] ? in_array($reward->blizzard_id, $kindProgress['owned_ids'], true) : null,
            ];
        }

        return [
            'kind' => $kindProgress['kind']->value,
            'available' => $kindProgress['available'],
            'owned' => $kindProgress['owned'],
            'total' => $kindProgress['total'],
            'items' => $items,
        ];
    }

    /**
     * @param  list<WowTaleboundReward>  $rewards
     * @return array<string, string> [kind:id => Wowhead path]
     */
    private function wowheadPaths(array $rewards): array
    {
        $mountSpells = [];
        foreach (WowMount::query()->whereNotNull('source_spell_id')->get(['id', 'source_spell_id']) as $wowMount) {
            $mountSpells[$wowMount->id] = $wowMount->source_spell_id;
        }

        $petCreatures = [];
        foreach (WowPet::query()->whereNotNull('creature_id')->get(['id', 'creature_id']) as $wowPet) {
            $petCreatures[$wowPet->id] = $wowPet->creature_id;
        }

        $paths = [];
        foreach ($rewards as $reward) {
            $path = match ($reward->kind) {
                TaleboundRewardKind::Mount => $this->path('spell', $mountSpells[$reward->blizzard_id] ?? null),
                TaleboundRewardKind::Pet => $this->path('npc', $petCreatures[$reward->blizzard_id] ?? null),
                TaleboundRewardKind::Toy => $this->path('item', $reward->item_id),
                TaleboundRewardKind::Title => $this->path('achievement', $reward->achievement_id),
            };

            if ($path !== null) {
                $paths[$this->key($reward)] = $path;
            }
        }

        return $paths;
    }

    private function path(string $type, ?int $id): ?string
    {
        return $id === null ? null : $type.'='.$id;
    }

    private function key(WowTaleboundReward $wowTaleboundReward): string
    {
        return $wowTaleboundReward->kind->value.':'.$wowTaleboundReward->blizzard_id;
    }

    /**
     * @param  list<int>|null  $completedAchievementIds
     * @return TaleboundAchievements
     */
    private function achievements(?array $completedAchievementIds): array
    {
        $locale = AppLocale::current();

        $items = array_values(WowAchievement::query()
            ->where('category_name_en', self::ACHIEVEMENT_CATEGORY)
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'name_fr', 'name_en', 'icon_url'])
            ->map(static fn (WowAchievement $wowAchievement): array => [
                'id' => $wowAchievement->id,
                'name' => $locale->pick($wowAchievement->name_fr, $wowAchievement->name_en),
                'icon_url' => $wowAchievement->icon_url,
                'is_completed' => $completedAchievementIds === null ? null : in_array($wowAchievement->id, $completedAchievementIds, true),
            ])
            ->all());

        return [
            'available' => $completedAchievementIds !== null,
            'completed' => count(array_filter(array_column($items, 'is_completed'))),
            'total' => count($items),
            'items' => $items,
        ];
    }
}
