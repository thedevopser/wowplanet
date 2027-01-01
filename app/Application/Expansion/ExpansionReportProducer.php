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
use Random\Randomizer;

/**
 * Compares the active catalogue with the versioned evidence and records what would change. It
 * writes nothing in the catalogue, and a report exists whole or not at all.
 *
 * @phpstan-type CountRow array{report_id: int, type: string, current_expansion: int|null, proposed_expansion: int, source: string, elements: int}
 * @phpstan-type ItemRow array{report_id: int, type: string, element_id: int, name_fr: string, current_expansion: int|null, proposed_expansion: int, source: string, change: string, blizzard_expansion: int|null, blizzard_method: string|null, blizzard_version: string|null, att_patch: int|null, tier_id: int|null, is_disagreement: bool, in_sample: bool}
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
        private Randomizer $randomizer,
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
        $draw = new ExpansionSampleDraw($this->randomizer);
        $counts = [];
        $items = [];

        foreach ($this->activeCatalogue->elements() as $catalogueElement) {
            $classifiedElement = $this->classify($catalogueElement, $loadedEvidence->evidence);
            $key = $classifiedElement->countKey();
            $counts[$key] = $this->countRow($report, $classifiedElement, ($counts[$key]['elements'] ?? 0) + 1);
            $draw->offer($classifiedElement);

            if ($classifiedElement->isListed()) {
                $items[$classifiedElement->key()] = $this->itemRow($report, $classifiedElement, inSample: false);
            }
        }

        foreach ($draw->elements() as $drawn) {
            $items[$drawn->key()] = $this->itemRow($report, $drawn, inSample: true);
        }

        ExpansionReportCount::query()->insert(array_values($counts));

        foreach (array_chunk($items, self::ROWS_PER_INSERT) as $chunk) {
            ExpansionReportItem::query()->insert($chunk);
        }

        return $report;
    }

    private function classify(CatalogueElement $catalogueElement, CatalogueEvidence $catalogueEvidence): ClassifiedElement
    {
        $blizzard = $catalogueEvidence->blizzardOf($catalogueElement->type, $catalogueElement->id);
        $att = $catalogueEvidence->attOf($catalogueElement->type, $catalogueElement->id);
        $tier = $catalogueElement->type === ClassifiedType::Recipe ? $catalogueEvidence->recipeTiers[$catalogueElement->id] ?? null : null;

        return new ClassifiedElement(
            $catalogueElement,
            $blizzard,
            $att,
            $tier,
            match ($catalogueElement->type) {
                ClassifiedType::Achievement => $this->expansionClassifier->classifyAchievement($catalogueElement->id, $blizzard, $att),
                ClassifiedType::Recipe => $this->expansionClassifier->classifyRecipe($tier, $blizzard, $att),
                default => $this->expansionClassifier->classify($blizzard, $att),
            },
            $this->expansionClassifier->arrival($blizzard, $att),
        );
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
     * @return ItemRow
     */
    private function itemRow(ExpansionReport $expansionReport, ClassifiedElement $classifiedElement, bool $inSample): array
    {
        $element = $classifiedElement->element;
        $blizzard = $classifiedElement->blizzardEvidence;

        return [
            'report_id' => $expansionReport->id,
            'type' => $element->type->value,
            'element_id' => $element->id,
            'name_fr' => $element->name,
            'current_expansion' => $element->expansion,
            'proposed_expansion' => $classifiedElement->verdict->expansion->value,
            'source' => $classifiedElement->verdict->source->value,
            'change' => $classifiedElement->change->value,
            'blizzard_expansion' => $blizzard?->expansion?->value,
            'blizzard_method' => $blizzard?->method->value,
            'blizzard_version' => $blizzard?->version->value,
            'att_patch' => $classifiedElement->attEvidence?->patch,
            'tier_id' => $classifiedElement->tier?->id,
            'is_disagreement' => $classifiedElement->verdict->isDisagreement,
            'in_sample' => $inSample,
        ];
    }
}
