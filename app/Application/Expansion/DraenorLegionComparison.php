<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Domain\Services\DraenorLegionOrder;
use App\Domain\ValueObjects\ClassifiedType;
use App\Domain\ValueObjects\ExpansionId;
use App\Models\ExpansionReport;
use App\Models\ExpansionReportItem;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Compares ATT with the order of the identifiers, for the achievements Blizzard places in
 * Draenor or Legion without telling which, and that the site leaves unclassified.
 *
 * @phpstan-import-type ReportItem from ReportItems
 *
 * @phpstan-type ComparedItem array{type: string, id: int, name: string, current: int|null, proposed: int, source: string, method: string|null, version: string|null, blizzard: int|null, attPatch: int|null, att: int|null, arrival: int|null, wowheadId: int|null, byIdentifier: int, isSame: bool}
 * @phpstan-type AnswerCounts array{same: int, other: int, neither: int}
 * @phpstan-type Comparison array{scope: string, counts: AnswerCounts, items: list<ComparedItem>, total: int, page: int, pageCount: int, perPage: int}
 */
final readonly class DraenorLegionComparison
{
    private const string SCOPE_ALL = 'all';

    private const string SCOPE_DIFFERENT = 'different';

    public function __construct(private ReportItems $reportItems) {}

    /**
     * @return Comparison
     */
    public function read(ExpansionReport $expansionReport, ?string $scope, int $page): array
    {
        $answers = $this->answers($expansionReport);
        $query = $this->listed($expansionReport);

        if ($scope !== self::SCOPE_ALL) {
            $scope = self::SCOPE_DIFFERENT;
            $query->whereNotIn('element_id', array_keys($answers, DraenorLegionAnswer::Same, true));
        }

        $listed = $this->reportItems->page($query, $page);

        return [
            ...$listed,
            'scope' => $scope,
            'counts' => [
                'same' => count(array_keys($answers, DraenorLegionAnswer::Same, true)),
                'other' => count(array_keys($answers, DraenorLegionAnswer::Other, true)),
                'neither' => count(array_keys($answers, DraenorLegionAnswer::Neither, true)),
            ],
            'items' => array_map(static fn (array $item): array => [
                ...$item,
                'byIdentifier' => DraenorLegionOrder::expansionOf($item['id'])->value,
                'isSame' => $answers[$item['id']] === DraenorLegionAnswer::Same,
            ], $listed['items']),
        ];
    }

    /**
     * @return array<int, DraenorLegionAnswer>
     */
    private function answers(ExpansionReport $expansionReport): array
    {
        $answers = [];

        foreach ($this->listed($expansionReport)->get() as $item) {
            $answers[$item->element_id] = DraenorLegionAnswer::between($item->attExpansion(), DraenorLegionOrder::expansionOf($item->element_id));
        }

        return $answers;
    }

    /**
     * @return HasMany<ExpansionReportItem, ExpansionReport>
     */
    private function listed(ExpansionReport $expansionReport): HasMany
    {
        return $expansionReport->items()
            ->where('type', ClassifiedType::Achievement->value)
            ->whereNotNull('blizzard_method')
            ->whereNull('blizzard_expansion')
            ->where('current_expansion', ExpansionId::UNCLASSIFIED)
            ->where('element_id', '>=', DraenorLegionOrder::FIRST_OF_DRAENOR);
    }
}
