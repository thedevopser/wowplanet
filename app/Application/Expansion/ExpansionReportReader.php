<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Domain\ValueObjects\ExpansionId;
use App\Models\ExpansionReport;
use App\Models\ExpansionReportCount;
use App\Models\ExpansionReportItem;

/**
 * Reads the last report as the page shows it. Totals come from its counts, never from its
 * items, which leave out the unchanged elements.
 *
 * @phpstan-import-type TypeSummary from ExpansionReportTotals
 * @phpstan-import-type ExpansionRow from ExpansionReportTotals
 * @phpstan-import-type Move from ExpansionReportTotals
 * @phpstan-import-type NatureCounts from ExpansionReportTotals
 *
 * @phpstan-type ReportHeader array{id: int, createdAt: string, fingerprint: string}
 * @phpstan-type ReportTiles array{active: int, datedByBlizzard: int, moved: int, proposedUnclassified: int}
 * @phpstan-type ReportSummary array{types: list<TypeSummary>, expansions: list<ExpansionRow>}
 * @phpstan-type ReportItem array{type: string, id: int, name: string, current: int|null, proposed: int, source: string, method: string|null, version: string|null}
 * @phpstan-type ReportChanges array{nature: string, from: string|null, to: string|null, natures: NatureCounts, fromValues: list<string>, toValues: list<string>, moves: list<Move>, items: list<ReportItem>, total: int, page: int, pageCount: int, perPage: int}
 */
final readonly class ExpansionReportReader
{
    private const int PER_PAGE = 50;

    private const int DISPLAYED_FINGERPRINT = 8;

    public function latest(): ?ExpansionReport
    {
        return ExpansionReport::query()->latest('id')->first();
    }

    /**
     * @return ReportHeader
     */
    public function header(ExpansionReport $expansionReport): array
    {
        return [
            'id' => $expansionReport->id,
            'createdAt' => $expansionReport->created_at->toIso8601String(),
            'fingerprint' => substr($expansionReport->evidence_fingerprint, 0, self::DISPLAYED_FINGERPRINT),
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
        $types = $expansionReportTotals->byType();

        return [
            'active' => array_sum(array_column($types, 'active')),
            'datedByBlizzard' => array_sum(array_column($types, 'datedByBlizzard')),
            'moved' => array_sum(array_column($types, 'moved')),
            'proposedUnclassified' => array_sum(array_column($types, 'proposedUnclassified')),
        ];
    }

    /**
     * @return ReportSummary
     */
    public function summary(ExpansionReportTotals $expansionReportTotals): array
    {
        return [
            'types' => $expansionReportTotals->byType(),
            'expansions' => $expansionReportTotals->byExpansion(),
        ];
    }

    /**
     * @return ReportChanges
     */
    public function changes(
        ExpansionReport $expansionReport,
        ExpansionReportTotals $expansionReportTotals,
        ?string $nature,
        ?string $from,
        ?string $to,
        int $page,
    ): array {
        $fromValues = $this->fromValues($expansionReportTotals);
        $toValues = [...$this->knownExpansions(), (string) ExpansionId::UNCLASSIFIED];
        $changesFilter = ChangesFilter::among($fromValues, $toValues, $nature, $from, $to);

        $query = $expansionReport->items()->where('change', $changesFilter->nature->value);

        if ($changesFilter->from !== null) {
            $query->where('current_expansion', $changesFilter->from === ChangesFilter::WITHOUT_EXPANSION ? null : (int) $changesFilter->from);
        }

        if ($changesFilter->to !== null) {
            $query->where('proposed_expansion', (int) $changesFilter->to);
        }

        $total = $query->count();
        $pageCount = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $pageCount);

        return [
            'nature' => $changesFilter->nature->value,
            'from' => $changesFilter->from,
            'to' => $changesFilter->to,
            'natures' => $expansionReportTotals->listedNatures(),
            'fromValues' => $fromValues,
            'toValues' => $toValues,
            'moves' => $expansionReportTotals->largestMoves(),
            'items' => array_values($query->orderBy('type')->orderBy('element_id')->forPage($page, self::PER_PAGE)->get()->map($this->item(...))->all()),
            'total' => $total,
            'page' => $page,
            'pageCount' => $pageCount,
            'perPage' => self::PER_PAGE,
        ];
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

    /**
     * @return ReportItem
     */
    private function item(ExpansionReportItem $expansionReportItem): array
    {
        return [
            'type' => $expansionReportItem->type->value,
            'id' => $expansionReportItem->element_id,
            'name' => $expansionReportItem->name_fr,
            'current' => $expansionReportItem->current_expansion,
            'proposed' => $expansionReportItem->proposed_expansion,
            'source' => $expansionReportItem->source->value,
            'method' => $expansionReportItem->blizzard_method?->value,
            'version' => $expansionReportItem->blizzard_version,
        ];
    }
}
