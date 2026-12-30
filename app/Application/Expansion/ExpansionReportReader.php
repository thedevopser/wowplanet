<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Domain\ValueObjects\AttEvidence;
use App\Domain\ValueObjects\ClassifiedType;
use App\Domain\ValueObjects\EvidenceSource;
use App\Domain\ValueObjects\ExpansionId;
use App\Models\ExpansionReport;
use App\Models\ExpansionReportCount;
use App\Models\ExpansionReportItem;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Reads the last report as the page shows it. Totals come from its counts, never from its
 * items, which leave out the unchanged elements.
 *
 * @phpstan-import-type Summary from ExpansionReportTotals
 * @phpstan-import-type TypeSummary from ExpansionReportTotals
 * @phpstan-import-type ExpansionRow from ExpansionReportTotals
 * @phpstan-import-type Move from ExpansionReportTotals
 * @phpstan-import-type ReportItem from ReportItems
 *
 * @phpstan-type ReportHeader array{id: int, createdAt: string, fingerprint: string, missingTypes: list<string>, hasSample: bool}
 * @phpstan-type ReportTiles array{active: int, moved: int, proposedUnclassified: int}
 * @phpstan-type ReportSummary array{types: list<TypeSummary>, whole: Summary, type: string, expansions: list<ExpansionRow>}
 * @phpstan-type ListedCounts array{moved: int, invalid: int, unclassified: int, off_tier: int}
 * @phpstan-type ReportChanges array{type: string|null, nature: string, from: string|null, to: string|null, natures: ListedCounts, fromValues: list<string>, toValues: list<string>, moves: list<Move>, items: list<ReportItem>, total: int, page: int, pageCount: int, perPage: int}
 */
final readonly class ExpansionReportReader
{
    private const int DISPLAYED_FINGERPRINT = 8;

    public function __construct(private ReportItems $reportItems) {}

    public function latest(): ?ExpansionReport
    {
        return ExpansionReport::query()->latest('id')->first();
    }

    /**
     * @return ReportHeader
     */
    public function header(ExpansionReport $expansionReport, ExpansionReportTotals $expansionReportTotals): array
    {
        return [
            'id' => $expansionReport->id,
            'createdAt' => $expansionReport->created_at->toIso8601String(),
            'fingerprint' => substr($expansionReport->evidence_fingerprint, 0, self::DISPLAYED_FINGERPRINT),
            'missingTypes' => $expansionReportTotals->missingTypes(),
            'hasSample' => $expansionReport->items()->where('in_sample', true)->exists(),
        ];
    }

    public function totals(ExpansionReport $expansionReport): ExpansionReportTotals
    {
        return new ExpansionReportTotals(array_values($expansionReport->counts()->get()->map(
            static fn (ExpansionReportCount $expansionReportCount): ReportCount => new ReportCount(
                $expansionReportCount->type,
                $expansionReportCount->current_expansion,
                $expansionReportCount->proposed_expansion,
                $expansionReportCount->source,
                $expansionReportCount->elements,
            ),
        )->all()));
    }

    /**
     * @return ReportTiles
     */
    public function tiles(ExpansionReportTotals $expansionReportTotals): array
    {
        $whole = $expansionReportTotals->whole();

        return [
            'active' => $whole['active'],
            'moved' => $whole['moved'],
            'proposedUnclassified' => $whole['proposedUnclassified'],
        ];
    }

    /**
     * The expansions are those of one type, the quests unless another one is asked for.
     *
     * @return ReportSummary
     */
    public function summary(ExpansionReportTotals $expansionReportTotals, ?string $type): array
    {
        $classifiedType = ClassifiedType::tryFrom($type ?? '') ?? ClassifiedType::Quest;

        return [
            'types' => $expansionReportTotals->byType(),
            'whole' => $expansionReportTotals->whole(),
            'type' => $classifiedType->value,
            'expansions' => $expansionReportTotals->ofType($classifiedType)->byExpansion(),
        ];
    }

    /**
     * @return ReportChanges
     */
    public function changes(
        ExpansionReport $expansionReport,
        ExpansionReportTotals $expansionReportTotals,
        ?string $type,
        ?string $nature,
        ?string $from,
        ?string $to,
        int $page,
    ): array {
        $fromValues = $this->fromValues($expansionReportTotals);
        $toValues = [...$this->knownExpansions(), (string) ExpansionId::UNCLASSIFIED];
        $changesFilter = ChangesFilter::among($fromValues, $toValues, $type, $nature, $from, $to);
        $query = $this->listed($expansionReport, $changesFilter->nature);

        if ($changesFilter->type instanceof ClassifiedType) {
            $query->where('type', $changesFilter->type->value);
        }

        if ($changesFilter->from !== null) {
            $query->where('current_expansion', $changesFilter->from === ChangesFilter::WITHOUT_EXPANSION ? null : (int) $changesFilter->from);
        }

        if ($changesFilter->to !== null) {
            $query->where('proposed_expansion', (int) $changesFilter->to);
        }

        return [
            'type' => $changesFilter->type?->value,
            'nature' => $changesFilter->nature->value,
            'from' => $changesFilter->from,
            'to' => $changesFilter->to,
            'natures' => [...$expansionReportTotals->listedNatures(), 'off_tier' => $this->listed($expansionReport, ListedNature::OffTier)->count()],
            'fromValues' => $fromValues,
            'toValues' => $toValues,
            'moves' => $expansionReportTotals->largestMoves(),
            ...$this->reportItems->page($query, $page),
        ];
    }

    /**
     * @return HasMany<ExpansionReportItem, ExpansionReport>
     */
    private function listed(ExpansionReport $expansionReport, ListedNature $listedNature): HasMany
    {
        return match ($listedNature) {
            ListedNature::OffTier => $expansionReport->items()
                ->where('source', EvidenceSource::Tier->value)
                ->whereRaw('coalesce(blizzard_expansion, att_patch / ? - 1) <> proposed_expansion', [AttEvidence::PATCHES_PER_EXPANSION]),
            ListedNature::Moved, ListedNature::Invalid, ListedNature::Unclassified => $expansionReport->items()
                ->where('change', $listedNature->value),
        };
    }

    /**
     * @return list<string>
     */
    private function fromValues(ExpansionReportTotals $expansionReportTotals): array
    {
        $values = $this->knownExpansions();

        foreach ($expansionReportTotals->byExpansion() as $row) {
            if ($row['before'] > 0) {
                $values[] = $row['expansion'] === null ? ChangesFilter::WITHOUT_EXPANSION : (string) $row['expansion'];
            }
        }

        return array_values(array_unique($values));
    }

    /**
     * @return list<string>
     */
    private function knownExpansions(): array
    {
        return array_map(strval(...), range(ExpansionId::CLASSIC, ExpansionId::MIDNIGHT));
    }
}
