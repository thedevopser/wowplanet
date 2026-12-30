<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Domain\ValueObjects\ClassifiedType;
use App\Models\ExpansionReport;
use App\Models\ExpansionReportItem;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The elements Blizzard and ATT date differently.
 *
 * @phpstan-import-type ReportItem from ReportItems
 *
 * @phpstan-type Disagreements array{type: string|null, counts: array<value-of<ClassifiedType>, int>, items: list<ReportItem>, total: int, page: int, pageCount: int, perPage: int}
 */
final readonly class ExpansionDisagreements
{
    public function __construct(private ReportItems $reportItems) {}

    /**
     * @return Disagreements
     */
    public function read(ExpansionReport $expansionReport, ?string $type, int $page): array
    {
        $classifiedType = ClassifiedType::tryFrom($type ?? '');

        return [
            'type' => $classifiedType?->value,
            'counts' => $this->counts($expansionReport),
            ...$this->reportItems->page($this->listed($expansionReport, $classifiedType), $page),
        ];
    }

    /**
     * @return array<value-of<ClassifiedType>, int>
     */
    private function counts(ExpansionReport $expansionReport): array
    {
        $counts = [];

        foreach (ClassifiedType::cases() as $type) {
            $counts[$type->value] = $this->listed($expansionReport, $type)->count();
        }

        return $counts;
    }

    /**
     * @return HasMany<ExpansionReportItem, ExpansionReport>
     */
    private function listed(ExpansionReport $expansionReport, ?ClassifiedType $classifiedType): HasMany
    {
        $query = $expansionReport->items()->where('is_disagreement', true);

        return $classifiedType instanceof ClassifiedType ? $query->where('type', $classifiedType->value) : $query;
    }
}
