<?php

declare(strict_types=1);

namespace App\Infrastructure\Blizzard\Importers;

use App\Infrastructure\Blizzard\BlizzardApiClient;
use App\Infrastructure\Blizzard\Concerns\ImportsFromBlizzardApi;
use App\Infrastructure\Blizzard\Responses\ResponsePayload;
use App\Infrastructure\Blizzard\Responses\TitleDocument;
use App\Models\WowTitle;

/**
 * The titles of the game and the achievements that give them.
 *
 * The two index calls, French and English, name every title. Only the detail of a title
 * links it to its achievements, at one call per title: a detail is read for the titles the
 * catalogue does not hold yet, and for all of them on a forced import. A detail that fails
 * leaves its title out, so that the next import examines it again rather than holding a
 * title without its achievements.
 *
 * An index that does not answer, or answers empty, leaves the catalogue untouched.
 */
final readonly class TitleImporter
{
    use ImportsFromBlizzardApi;

    private const string INDEX_ENDPOINT = 'data/wow/title/index';

    private const string DETAIL_ENDPOINT = 'data/wow/title/%d';

    private const string LIST_KEY = 'titles';

    public function __construct(BlizzardApiClient $blizzardApiClient)
    {
        $this->blizzardApiClient = $blizzardApiClient;
    }

    public function import(bool $force): void
    {
        $names = $this->fetchFrenchNames();
        if ($names === []) {
            $this->info('  ERROR: title index unavailable, title catalogue left untouched.');

            return;
        }

        $englishNames = $this->fetchEnglishIndexNames(self::INDEX_ENDPOINT, self::LIST_KEY);
        $existing = $this->existingRows();
        $examined = $this->examine($force ? array_keys($names) : array_keys(array_diff_key($names, $existing)));

        $kept = 0;
        $changed = [];
        foreach ($names as $titleId => $nameFr) {
            $achievementIds = $examined[$titleId] ?? $existing[$titleId]['achievement_ids'] ?? null;
            if ($achievementIds === null) {
                continue;
            }

            $kept++;
            $row = ['name_fr' => $nameFr, 'name_en' => $englishNames[$titleId] ?? null, 'achievement_ids' => $achievementIds];
            if ($row !== ($existing[$titleId] ?? null)) {
                $changed[] = ['id' => $titleId, ...$row, 'achievement_ids' => json_encode($achievementIds, JSON_THROW_ON_ERROR)];
            }
        }

        // Only the rows that changed are written: the report counts as updated every row
        // whose timestamp moved during the stage.
        WowTitle::query()->upsert($changed, uniqueBy: ['id'], update: ['name_fr', 'name_en', 'achievement_ids']);
        $this->deleteRowsOutsideCatalog(WowTitle::class, array_keys($names), 'titles');

        $this->info(sprintf('Title catalogue: %d titles, %d details read, %d written.', $kept, count($examined), count($changed)));
    }

    /**
     * @return array<int, string>
     */
    private function fetchFrenchNames(): array
    {
        $index = $this->fetchWithRetry(self::INDEX_ENDPOINT);
        if (! $index instanceof ResponsePayload) {
            return [];
        }

        $names = [];
        foreach ($index->objectList(self::LIST_KEY) as $entry) {
            $id = $entry->optionalInt('id') ?? 0;
            $name = trim($entry->optionalString('name') ?? '');
            if ($id > 0 && $name !== '') {
                $names[$id] = $name;
            }
        }

        return $names;
    }

    /**
     * @return array<int, array{name_fr: string, name_en: string|null, achievement_ids: list<int>}>
     */
    private function existingRows(): array
    {
        $rows = [];

        foreach (WowTitle::query()->get(['id', 'name_fr', 'name_en', 'achievement_ids']) as $wowTitle) {
            $rows[$wowTitle->id] = [
                'name_fr' => $wowTitle->name_fr,
                'name_en' => $wowTitle->name_en,
                'achievement_ids' => $wowTitle->achievement_ids,
            ];
        }

        return $rows;
    }

    /**
     * @param  list<int>  $titleIds
     * @return array<int, list<int>> [title_id => achievement ids], the titles whose detail answered
     */
    private function examine(array $titleIds): array
    {
        if ($titleIds === []) {
            return [];
        }

        $this->info(sprintf('Reading %d title details...', count($titleIds)));

        $endpoints = [];
        foreach ($titleIds as $titleId) {
            $endpoints[$titleId] = sprintf(self::DETAIL_ENDPOINT, $titleId);
        }

        $examined = [];
        foreach ($this->fetchBatchAsync($endpoints) as $titleId => $responsePayload) {
            if ($responsePayload instanceof ResponsePayload) {
                $examined[(int) $titleId] = TitleDocument::fromPayload($responsePayload)->achievementIds;
            }
        }

        return $examined;
    }
}
