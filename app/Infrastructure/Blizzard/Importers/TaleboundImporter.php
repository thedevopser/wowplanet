<?php

declare(strict_types=1);

namespace App\Infrastructure\Blizzard\Importers;

use App\Domain\Services\TaleboundSource;
use App\Domain\ValueObjects\TaleboundRewardKind;
use App\Infrastructure\Blizzard\BlizzardApiClient;
use App\Infrastructure\Blizzard\Concerns\ImportsFromBlizzardApi;
use App\Infrastructure\Blizzard\Responses\MediaIconResponse;
use App\Infrastructure\Blizzard\Responses\ResponsePayload;
use App\Infrastructure\Blizzard\Responses\ToyDocument;
use App\Infrastructure\Reference\ReferenceMaps;
use App\Models\WowAchievement;
use App\Models\WowMount;
use App\Models\WowPet;
use App\Models\WowTaleboundReward;
use App\Models\WowTitle;

/**
 * The rewards of the Talebound game mode: collectibles marked by the in-game source texts of
 * the socle, and titles given by an achievement of the Talebound category.
 *
 * Mounts and pets are already in their own catalogues, imported by the stages before this
 * one: their names and icons are copied from there. Toys have no catalogue of their own and
 * take theirs from the API, one detail per locale and the media of their item. A toy whose
 * calls fail keeps what the catalogue knew of it; one it never knew waits for the next
 * import rather than entering without a name.
 *
 * A title takes its names from the title catalogue, refreshed by `TitleImporter` just before,
 * and the icon of the Talebound achievement that gives it: a title has no icon of its own.
 *
 * @phpstan-type RewardRow array{kind: string, blizzard_id: int, item_id: int|null, name_fr: string, name_en: string|null, icon_url: string|null, achievement_id: int|null}
 */
final readonly class TaleboundImporter
{
    use ImportsFromBlizzardApi;

    private const string TOY_ENDPOINT = 'data/wow/toy/%d';

    private const string ITEM_MEDIA_ENDPOINT = 'data/wow/media/item/%d';

    private const int SAVE_CHUNK = 500;

    /** The English name of the achievement category of the game mode, the same in every locale of the API. */
    private const string ACHIEVEMENT_CATEGORY = 'Talebound';

    public function __construct(
        BlizzardApiClient $blizzardApiClient,
        private ReferenceMaps $referenceMaps,
        private TaleboundSource $taleboundSource,
    ) {
        $this->blizzardApiClient = $blizzardApiClient;
    }

    public function import(): void
    {
        $existing = $this->existingRows();

        $rows = [
            ...$this->mountRows(),
            ...$this->petRows(),
            ...$this->toyRows($existing),
            ...$this->titleRows(),
        ];

        $this->saveRows($rows, $existing);
    }

    /**
     * @return list<RewardRow>
     */
    private function mountRows(): array
    {
        $ids = $this->markedIds($this->referenceMaps->mountSourceTexts());

        return array_values(WowMount::query()->whereIn('id', $ids)->orderBy('id')->get(['id', 'name_fr', 'name_en', 'icon_url'])
            ->map(static fn (WowMount $wowMount): array => self::row(TaleboundRewardKind::Mount, $wowMount->id, null, $wowMount->name_fr, $wowMount->name_en, $wowMount->icon_url))
            ->all());
    }

    /**
     * @return list<RewardRow>
     */
    private function petRows(): array
    {
        $ids = $this->markedIds($this->referenceMaps->petSourceTexts());

        return array_values(WowPet::query()->whereIn('id', $ids)->orderBy('id')->get(['id', 'name_fr', 'name_en', 'icon_url'])
            ->map(static fn (WowPet $wowPet): array => self::row(TaleboundRewardKind::Pet, $wowPet->id, null, $wowPet->name_fr, $wowPet->name_en, $wowPet->icon_url))
            ->all());
    }

    /**
     * @param  array<string, RewardRow>  $existing
     * @return list<RewardRow>
     */
    private function toyRows(array $existing): array
    {
        $toys = array_filter(
            $this->referenceMaps->toySources(),
            fn (array $toy): bool => $this->taleboundSource->matches($toy['source_text']),
        );

        if ($toys === []) {
            return [];
        }

        $this->info(sprintf('Fetching %d Talebound toys...', count($toys)));

        $endpoints = [];
        foreach (array_keys($toys) as $toyId) {
            $endpoints[$toyId] = sprintf(self::TOY_ENDPOINT, $toyId);
        }

        $french = $this->toyDocuments($this->fetchBatchAsync($endpoints));
        $english = $this->toyDocuments($this->fetchBatchAsync($endpoints, query: self::ENGLISH_QUERY));
        $icons = $this->itemIcons($toys);

        $rows = [];
        foreach ($toys as $toyId => $toy) {
            $previous = $existing[self::key(TaleboundRewardKind::Toy->value, $toyId)] ?? null;
            $nameFr = $french[$toyId]->name ?? $previous['name_fr'] ?? null;

            if ($nameFr === null) {
                continue;
            }

            $itemId = $french[$toyId]->itemId ?? $toy['item_id'];

            $rows[] = self::row(
                TaleboundRewardKind::Toy,
                $toyId,
                $itemId,
                $nameFr,
                $english[$toyId]->name ?? $previous['name_en'] ?? null,
                ($itemId === null ? null : $icons[$itemId] ?? null) ?? $previous['icon_url'] ?? null,
            );
        }

        return $rows;
    }

    /**
     * @return list<RewardRow>
     */
    private function titleRows(): array
    {
        $icons = WowAchievement::query()
            ->where('category_name_en', self::ACHIEVEMENT_CATEGORY)
            ->pluck('icon_url', 'id')
            ->all();

        $rows = [];
        foreach (WowTitle::query()->orderBy('id')->get(['id', 'name_fr', 'name_en', 'achievement_ids']) as $wowTitle) {
            $achievementId = array_find($wowTitle->achievement_ids, static fn (int $id): bool => array_key_exists($id, $icons));
            if ($achievementId === null) {
                continue;
            }

            $icon = $icons[$achievementId];
            $rows[] = [
                ...self::row(TaleboundRewardKind::Title, $wowTitle->id, null, $wowTitle->name_fr, $wowTitle->name_en, is_string($icon) ? $icon : null),
                'achievement_id' => $achievementId,
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string|int, ResponsePayload|null>  $responses
     * @return array<int, ToyDocument>
     */
    private function toyDocuments(array $responses): array
    {
        $documents = [];

        foreach ($responses as $toyId => $responsePayload) {
            if ($responsePayload instanceof ResponsePayload) {
                $documents[(int) $toyId] = ToyDocument::fromPayload($responsePayload);
            }
        }

        return $documents;
    }

    /**
     * @param  array<int, array{item_id: int|null, source_text: string}>  $toys
     * @return array<int, string> [item_id => icon_url]
     */
    private function itemIcons(array $toys): array
    {
        $endpoints = [];
        foreach ($toys as $toy) {
            if ($toy['item_id'] !== null) {
                $endpoints[$toy['item_id']] = sprintf(self::ITEM_MEDIA_ENDPOINT, $toy['item_id']);
            }
        }

        $icons = [];
        foreach ($this->fetchBatchAsync($endpoints) as $itemId => $responsePayload) {
            $iconUrl = $responsePayload instanceof ResponsePayload ? MediaIconResponse::fromPayload($responsePayload)->iconUrl : null;
            if ($iconUrl !== null) {
                $icons[(int) $itemId] = $iconUrl;
            }
        }

        return $icons;
    }

    /**
     * @param  array<int, string>  $sourceTexts
     * @return list<int>
     */
    private function markedIds(array $sourceTexts): array
    {
        return array_keys(array_filter($sourceTexts, $this->taleboundSource->matches(...)));
    }

    /**
     * @return array<string, RewardRow>
     */
    private function existingRows(): array
    {
        $rows = [];

        foreach (WowTaleboundReward::query()->get() as $wowTaleboundReward) {
            $rows[self::key($wowTaleboundReward->kind->value, $wowTaleboundReward->blizzard_id)] = [
                ...self::row(
                    $wowTaleboundReward->kind,
                    $wowTaleboundReward->blizzard_id,
                    $wowTaleboundReward->item_id,
                    $wowTaleboundReward->name_fr,
                    $wowTaleboundReward->name_en,
                    $wowTaleboundReward->icon_url,
                ),
                'achievement_id' => $wowTaleboundReward->achievement_id,
            ];
        }

        return $rows;
    }

    /**
     * Only the rows that changed are written: the report counts as updated every row whose
     * timestamp moved during the stage.
     *
     * @param  list<RewardRow>  $rows
     * @param  array<string, RewardRow>  $existing
     */
    private function saveRows(array $rows, array $existing): void
    {
        $changed = array_values(array_filter(
            $rows,
            static fn (array $row): bool => ($existing[self::key($row['kind'], $row['blizzard_id'])] ?? null) !== $row,
        ));

        foreach (array_chunk($changed, self::SAVE_CHUNK) as $chunk) {
            WowTaleboundReward::query()->upsert(
                $chunk,
                uniqueBy: ['kind', 'blizzard_id'],
                update: ['item_id', 'name_fr', 'name_en', 'icon_url', 'achievement_id'],
            );
        }

        foreach (TaleboundRewardKind::cases() as $kind) {
            $this->deleteStaleRows($kind, $rows);
        }

        $this->info(sprintf(
            'Talebound catalogue: %d mounts, %d pets, %d toys, %d titles.',
            $this->countOf(TaleboundRewardKind::Mount, $rows),
            $this->countOf(TaleboundRewardKind::Pet, $rows),
            $this->countOf(TaleboundRewardKind::Toy, $rows),
            $this->countOf(TaleboundRewardKind::Title, $rows),
        ));
    }

    /**
     * @param  list<RewardRow>  $rows
     */
    private function deleteStaleRows(TaleboundRewardKind $taleboundRewardKind, array $rows): void
    {
        $keptIds = array_column(
            array_filter($rows, static fn (array $row): bool => $row['kind'] === $taleboundRewardKind->value),
            'blizzard_id',
        );

        WowTaleboundReward::query()
            ->where('kind', $taleboundRewardKind)
            ->whereNotIn('blizzard_id', $keptIds)
            ->delete();
    }

    /**
     * @param  list<RewardRow>  $rows
     */
    private function countOf(TaleboundRewardKind $taleboundRewardKind, array $rows): int
    {
        return count(array_filter($rows, static fn (array $row): bool => $row['kind'] === $taleboundRewardKind->value));
    }

    /**
     * @return RewardRow
     */
    private static function row(TaleboundRewardKind $taleboundRewardKind, int $blizzardId, ?int $itemId, string $nameFr, ?string $nameEn, ?string $iconUrl): array
    {
        return [
            'kind' => $taleboundRewardKind->value,
            'blizzard_id' => $blizzardId,
            'item_id' => $itemId,
            'name_fr' => $nameFr,
            'name_en' => $nameEn,
            'icon_url' => $iconUrl,
            'achievement_id' => null,
        ];
    }

    private static function key(string $kind, int $blizzardId): string
    {
        return $kind.':'.$blizzardId;
    }
}
