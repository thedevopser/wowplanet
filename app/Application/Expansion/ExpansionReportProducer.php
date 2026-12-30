<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Application\Import\CurrentImport;
use App\Application\Import\ImportAlreadyRunningException;
use App\Domain\Services\ExpansionClassifier;
use App\Domain\ValueObjects\ClassifiedType;
use App\Infrastructure\Expansion\CatalogueEvidence;
use App\Infrastructure\Expansion\Exceptions\UnreadableEvidenceException;
use App\Infrastructure\Expansion\ExpansionEvidenceStore;
use App\Infrastructure\Expansion\LoadedEvidence;
use App\Infrastructure\Logging\AdminAudit;
use App\Models\ExpansionReport;
use App\Models\ExpansionReportCount;
use App\Models\ExpansionReportItem;
use Illuminate\Support\Facades\DB;

/**
 * Compares the active catalogue with the versioned evidence and records what would change. It
 * writes nothing in the catalogue, and a report exists whole or not at all.
 *
 * @phpstan-type CountRow array{report_id: int, type: string, current_expansion: int|null, proposed_expansion: int, source: string, elements: int}
 * @phpstan-type ItemRow array{report_id: int, type: string, element_id: int, name_fr: string, current_expansion: int|null, proposed_expansion: int, source: string, change: string, blizzard_expansion: int|null, blizzard_method: string|null, blizzard_version: string|null, tier_id: int|null}
 */
final readonly class ExpansionReportProducer
{
    private const int ROWS_PER_INSERT = 1000;

    public function __construct(
        private CurrentImport $currentImport,
        private ExpansionEvidenceStore $expansionEvidenceStore,
        private ActiveCatalogue $activeCatalogue,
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

        foreach ($this->activeCatalogue->elements() as $catalogueElement) {
            $classifiedElement = $this->classify($catalogueElement, $loadedEvidence->evidence);
            $key = $classifiedElement->countKey();
            $counts[$key] = $this->countRow($report, $classifiedElement, ($counts[$key]['elements'] ?? 0) + 1);
            array_push($items, ...$this->itemRows($report, $classifiedElement));
        }

        ExpansionReportCount::query()->insert(array_values($counts));

        foreach (array_chunk($items, self::ROWS_PER_INSERT) as $chunk) {
            ExpansionReportItem::query()->insert($chunk);
        }

        return $report;
    }

    private function classify(CatalogueElement $catalogueElement, CatalogueEvidence $catalogueEvidence): ClassifiedElement
    {
        $evidence = $catalogueEvidence->blizzardOf($catalogueElement->type, $catalogueElement->id);

        if ($catalogueElement->type !== ClassifiedType::Recipe) {
            return new ClassifiedElement($catalogueElement, $evidence, null, $this->expansionClassifier->classify($evidence));
        }

        $tier = $catalogueEvidence->recipeTiers[$catalogueElement->id] ?? null;

        return new ClassifiedElement($catalogueElement, $evidence, $tier, $this->expansionClassifier->classifyRecipe($tier));
    }

    /**
     * @return CountRow
     */
    private function countRow(ExpansionReport $expansionReport, ClassifiedElement $classifiedElement, int $elements): array
    {
        return [
            'report_id' => $expansionReport->id,
            'type' => $classifiedElement->element->type->value,
            'current_expansion' => $classifiedElement->element->expansion,
            'proposed_expansion' => $classifiedElement->verdict->expansion->value,
            'source' => $classifiedElement->verdict->source->value,
            'elements' => $elements,
        ];
    }

    /**
     * @return list<ItemRow>
     */
    private function itemRows(ExpansionReport $expansionReport, ClassifiedElement $classifiedElement): array
    {
        if (! $classifiedElement->isListed()) {
            return [];
        }

        $element = $classifiedElement->element;
        $evidence = $classifiedElement->evidence;

        return [[
            'report_id' => $expansionReport->id,
            'type' => $element->type->value,
            'element_id' => $element->id,
            'name_fr' => $element->name,
            'current_expansion' => $element->expansion,
            'proposed_expansion' => $classifiedElement->verdict->expansion->value,
            'source' => $classifiedElement->verdict->source->value,
            'change' => $classifiedElement->change->value,
            'blizzard_expansion' => $evidence?->expansion?->value,
            'blizzard_method' => $evidence?->method->value,
            'blizzard_version' => $evidence?->version->value,
            'tier_id' => $classifiedElement->tier?->id,
        ]];
    }
}
