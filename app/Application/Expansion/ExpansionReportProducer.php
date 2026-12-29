<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Application\Import\CurrentImport;
use App\Application\Import\ImportAlreadyRunningException;
use App\Domain\Services\ExpansionClassifier;
use App\Domain\ValueObjects\ClassifiedType;
use App\Infrastructure\Expansion\Exceptions\UnreadableEvidenceException;
use App\Infrastructure\Expansion\ExpansionEvidenceStore;
use App\Infrastructure\Expansion\LoadedEvidence;
use App\Infrastructure\Logging\AdminAudit;
use App\Models\ExpansionReport;
use App\Models\ExpansionReportCount;
use App\Models\ExpansionReportItem;
use App\Models\WowQuest;
use Illuminate\Support\Facades\DB;

/**
 * Compares the active catalogue with the versioned evidence and records what would change. It
 * writes nothing in the catalogue, and a report exists whole or not at all.
 *
 * @phpstan-type CountRow array{report_id: int, type: string, current_expansion: int, proposed_expansion: int, source: string, elements: int}
 * @phpstan-type ItemRow array{report_id: int, type: string, element_id: int, name_fr: string, current_expansion: int, proposed_expansion: int, source: string, change: string, blizzard_expansion: int|null, blizzard_method: string|null, blizzard_version: string|null}
 */
final readonly class ExpansionReportProducer
{
    private const int ROWS_PER_INSERT = 1000;

    public function __construct(
        private CurrentImport $currentImport,
        private ExpansionEvidenceStore $expansionEvidenceStore,
        private ExpansionClassifier $expansionClassifier,
        private AdminAudit $adminAudit,
    ) {}

    /**
     * @throws ImportAlreadyRunningException
     * @throws UnreadableEvidenceException
     */
    public function produce(string $actor): ExpansionReport
    {
        $this->refuseDuringImport();

        $loadedEvidence = $this->expansionEvidenceStore->load();
        $report = DB::transaction(function () use ($loadedEvidence): ExpansionReport {
            // PostgreSQL only takes the level before the first query of the outermost transaction.
            if (DB::transactionLevel() === 1) {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            }

            return $this->write($loadedEvidence);
        });

        $this->adminAudit->record('Expansion report produced from the admin panel', $actor, [
            'reportId' => $report->id,
            'fingerprint' => $report->evidence_fingerprint,
        ]);

        return $report;
    }

    private function refuseDuringImport(): void
    {
        $running = $this->currentImport->jobId();

        if ($running !== null) {
            throw ImportAlreadyRunningException::since($running, (int) $this->currentImport->startedAt(), now()->getTimestamp());
        }
    }

    private function write(LoadedEvidence $loadedEvidence): ExpansionReport
    {
        $report = ExpansionReport::query()->create(['evidence_fingerprint' => $loadedEvidence->fingerprint]);
        $counts = [];
        $items = [];

        foreach ($this->classifiedQuests($loadedEvidence) as $classifiedQuest) {
            $key = $classifiedQuest->countKey();
            $counts[$key] = $this->countRow($report, $classifiedQuest, ($counts[$key]['elements'] ?? 0) + 1);
            array_push($items, ...$this->itemRows($report, $classifiedQuest));
        }

        ExpansionReportCount::query()->insert(array_values($counts));

        foreach (array_chunk($items, self::ROWS_PER_INSERT) as $chunk) {
            ExpansionReportItem::query()->insert($chunk);
        }

        return $report;
    }

    /**
     * @return \Generator<int, ClassifiedQuest>
     */
    private function classifiedQuests(LoadedEvidence $loadedEvidence): \Generator
    {
        $quests = WowQuest::query()->select(['id', 'name_fr', 'expansion_id'])->where('is_active', true)->orderBy('id');

        foreach ($quests->cursor() as $quest) {
            $evidence = $loadedEvidence->quests[$quest->id] ?? null;

            yield new ClassifiedQuest($quest, $evidence, $this->expansionClassifier->classify($evidence));
        }
    }

    /**
     * @return CountRow
     */
    private function countRow(ExpansionReport $expansionReport, ClassifiedQuest $classifiedQuest, int $elements): array
    {
        return [
            'report_id' => $expansionReport->id,
            'type' => ClassifiedType::Quest->value,
            'current_expansion' => $classifiedQuest->quest->expansion_id,
            'proposed_expansion' => $classifiedQuest->verdict->expansion->value,
            'source' => $classifiedQuest->verdict->source->value,
            'elements' => $elements,
        ];
    }

    /**
     * @return list<ItemRow>
     */
    private function itemRows(ExpansionReport $expansionReport, ClassifiedQuest $classifiedQuest): array
    {
        if (! $classifiedQuest->isListed()) {
            return [];
        }

        $quest = $classifiedQuest->quest;
        $evidence = $classifiedQuest->evidence;

        return [[
            'report_id' => $expansionReport->id,
            'type' => ClassifiedType::Quest->value,
            'element_id' => $quest->id,
            'name_fr' => $quest->name_fr,
            'current_expansion' => $quest->expansion_id,
            'proposed_expansion' => $classifiedQuest->verdict->expansion->value,
            'source' => $classifiedQuest->verdict->source->value,
            'change' => $classifiedQuest->change->value,
            'blizzard_expansion' => $evidence?->expansion?->value,
            'blizzard_method' => $evidence?->method->value,
            'blizzard_version' => $evidence?->version->value,
        ]];
    }
}
