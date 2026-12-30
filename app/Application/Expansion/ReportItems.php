<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Domain\ValueObjects\ClassifiedType;
use App\Models\ExpansionReport;
use App\Models\ExpansionReportItem;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lists the elements of a report as the page shows them, by type in the order of the summary,
 * then by identifier.
 *
 * @phpstan-type ReportItem array{type: string, id: int, name: string, current: int|null, proposed: int, source: string, method: string|null, version: string|null, blizzard: int|null, attPatch: int|null, att: int|null, arrival: int|null, wowheadId: int|null}
 * @phpstan-type ItemPage array{items: list<ReportItem>, total: int, page: int, pageCount: int, perPage: int}
 */
final readonly class ReportItems
{
    private const int PER_PAGE = 50;

    public function __construct(private WowheadReferences $wowheadReferences) {}

    /**
     * A page past the last one gives the last one.
     *
     * @param  HasMany<ExpansionReportItem, ExpansionReport>  $query
     * @return ItemPage
     */
    public function page(HasMany $query, int $page): array
    {
        $total = $query->count();
        $pageCount = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $pageCount);

        return [
            'items' => $this->all($query->forPage($page, self::PER_PAGE)),
            'total' => $total,
            'page' => $page,
            'pageCount' => $pageCount,
            'perPage' => self::PER_PAGE,
        ];
    }

    /**
     * @param  HasMany<ExpansionReportItem, ExpansionReport>  $query
     * @return list<ReportItem>
     */
    public function all(HasMany $query): array
    {
        $types = '{'.implode(',', array_column(ClassifiedType::cases(), 'value')).'}';
        $items = array_values($query
            ->orderByRaw('array_position(?::text[], type::text)', [$types])
            ->orderBy('element_id')
            ->get()
            ->all());
        $references = $this->wowheadReferences->of($items);

        return array_map(
            fn (ExpansionReportItem $expansionReportItem): array => $this->item(
                $expansionReportItem,
                $references[$expansionReportItem->type->value][$expansionReportItem->element_id] ?? null,
            ),
            $items,
        );
    }

    /**
     * @return ReportItem
     */
    private function item(ExpansionReportItem $expansionReportItem, ?int $wowheadId): array
    {
        $att = $expansionReportItem->attExpansion();

        return [
            'type' => $expansionReportItem->type->value,
            'id' => $expansionReportItem->element_id,
            'name' => $expansionReportItem->name_fr,
            'current' => $expansionReportItem->current_expansion,
            'proposed' => $expansionReportItem->proposed_expansion,
            'source' => $expansionReportItem->source->value,
            'method' => $expansionReportItem->blizzard_method?->value,
            'version' => $expansionReportItem->blizzard_version,
            'blizzard' => $expansionReportItem->blizzard_expansion,
            'attPatch' => $expansionReportItem->att_patch,
            'att' => $att,
            'arrival' => $expansionReportItem->type === ClassifiedType::Recipe ? $expansionReportItem->blizzard_expansion ?? $att : null,
            'wowheadId' => $wowheadId,
        ];
    }
}
