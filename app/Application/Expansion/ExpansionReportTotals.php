<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Domain\ValueObjects\ClassifiedType;
use App\Domain\ValueObjects\EvidenceSource;
use App\Domain\ValueObjects\ExpansionChange;
use App\Domain\ValueObjects\ExpansionId;

/**
 * Every total of the page, added up from the counts of a report.
 *
 * @phpstan-type Summary array{active: int, datedByBlizzard: int, unchanged: int, moved: int, firstDated: int, unclassified: int, invalid: int, proposedUnclassified: int}
 * @phpstan-type TypeSummary array{type: string, active: int, datedByBlizzard: int, unchanged: int, moved: int, firstDated: int, unclassified: int, invalid: int, proposedUnclassified: int}
 * @phpstan-type ExpansionRow array{expansion: int|null, before: int, after: int}
 * @phpstan-type Move array{type: string, from: int|null, to: int, elements: int}
 * @phpstan-type NatureCounts array{moved: int, invalid: int, unclassified: int}
 */
final readonly class ExpansionReportTotals
{
    // @pest-mutate-ignore
    private const int LARGEST_MOVES = 6;

    /**
     * @param  list<ReportCount>  $counts
     */
    public function __construct(private array $counts) {}

    /**
     * The types the report holds, in their order.
     *
     * @return list<TypeSummary>
     */
    public function byType(): array
    {
        return array_map(
            fn (ClassifiedType $classifiedType): array => ['type' => $classifiedType->value, ...$this->ofType($classifiedType)->whole()],
            array_values(array_filter(ClassifiedType::cases(), $this->holds(...))),
        );
    }

    /**
     * The types the report knows nothing of, because it was made before they were
     * dated, or while the catalogue held no active element of theirs.
     *
     * @return list<string>
     */
    public function missingTypes(): array
    {
        return array_values(array_diff(array_column(ClassifiedType::cases(), 'value'), array_column($this->byType(), 'type')));
    }

    public function ofType(ClassifiedType $classifiedType): self
    {
        return new self(array_values(array_filter(
            $this->counts,
            static fn (ReportCount $reportCount): bool => $reportCount->type === $classifiedType,
        )));
    }

    /**
     * The tier of a recipe is read in the files of Blizzard too: it counts as one of its dates.
     *
     * @return Summary
     */
    public function whole(): array
    {
        return [
            'active' => $this->sum(static fn (): bool => true),
            'datedByBlizzard' => $this->sum(static fn (ReportCount $reportCount): bool => in_array($reportCount->source, [EvidenceSource::Blizzard, EvidenceSource::Tier], true)),
            'unchanged' => $this->sum($this->isChange(ExpansionChange::Unchanged)),
            'moved' => $this->sum($this->isChange(ExpansionChange::Moved)),
            'firstDated' => $this->sum($this->isChange(ExpansionChange::FirstDated)),
            'unclassified' => $this->sum($this->isChange(ExpansionChange::Unclassified)),
            'invalid' => $this->sum($this->isChange(ExpansionChange::Invalid)),
            'proposedUnclassified' => $this->sum(static fn (ReportCount $reportCount): bool => $reportCount->proposed === ExpansionId::UNCLASSIFIED),
        ];
    }

    /**
     * The expansions in order, then what is in none of them: unclassified, without expansion,
     * and the values that do not exist, each only when it holds something.
     *
     * @return list<ExpansionRow>
     */
    public function byExpansion(): array
    {
        $rows = [];

        foreach (range(ExpansionId::CLASSIC, ExpansionId::MIDNIGHT) as $expansion) {
            $rows[] = $this->rowOf($expansion);
        }

        $odd = array_map($this->rowOf(...), [ExpansionId::UNCLASSIFIED, null, ...$this->invalidExpansions()]);

        return [...$rows, ...array_values(array_filter($odd, static fn (array $row): bool => $row['before'] + $row['after'] > 0))];
    }

    /**
     * @return list<Move>
     */
    public function largestMoves(): array
    {
        $moves = [];

        foreach (ClassifiedType::cases() as $type) {
            array_push($moves, ...$this->ofType($type)->moves($type));
        }

        // The sort is stable: moves of the same size keep the order of their types.
        usort($moves, static fn (array $first, array $second): int => $second['elements'] <=> $first['elements']);

        return array_slice($moves, 0, self::LARGEST_MOVES);
    }

    /**
     * @return NatureCounts
     */
    public function listedNatures(): array
    {
        return [
            'moved' => $this->sum($this->isChange(ExpansionChange::Moved)),
            'invalid' => $this->sum($this->isChange(ExpansionChange::Invalid)),
            'unclassified' => $this->sum($this->isChange(ExpansionChange::Unclassified)),
        ];
    }

    /**
     * @return list<Move>
     */
    private function moves(ClassifiedType $classifiedType): array
    {
        $moves = [];

        foreach (array_filter($this->counts, $this->isChange(ExpansionChange::Moved)) as $count) {
            $key = $count->current.':'.$count->proposed;
            $moves[$key] = [
                'type' => $classifiedType->value,
                'from' => $count->current,
                'to' => $count->proposed,
                'elements' => ($moves[$key]['elements'] ?? 0) + $count->elements,
            ];
        }

        usort($moves, static fn (array $first, array $second): int => [$first['from'], $first['to']] <=> [$second['from'], $second['to']]);

        return $moves;
    }

    private function holds(ClassifiedType $classifiedType): bool
    {
        return array_any($this->counts, static fn (ReportCount $reportCount): bool => $reportCount->type === $classifiedType);
    }

    /**
     * @return ExpansionRow
     */
    private function rowOf(?int $expansion): array
    {
        return [
            'expansion' => $expansion,
            'before' => $this->sum(static fn (ReportCount $reportCount): bool => $reportCount->current === $expansion),
            'after' => $this->sum(static fn (ReportCount $reportCount): bool => $reportCount->proposed === $expansion),
        ];
    }

    /**
     * @return list<int>
     */
    private function invalidExpansions(): array
    {
        $current = array_map(static fn (ReportCount $reportCount): ?int => $reportCount->current, $this->counts);
        $invalid = array_unique(array_filter(
            $current,
            static fn (?int $expansion): bool => $expansion !== null && ! ExpansionId::exists($expansion),
        ));

        sort($invalid);

        return $invalid;
    }

    /**
     * @return \Closure(ReportCount): bool
     */
    private function isChange(ExpansionChange $expansionChange): \Closure
    {
        return static fn (ReportCount $reportCount): bool => $reportCount->change() === $expansionChange;
    }

    /**
     * @param  \Closure(ReportCount): bool  $matches
     */
    private function sum(\Closure $matches): int
    {
        return array_sum(array_map(
            static fn (ReportCount $reportCount): int => $reportCount->elements,
            array_filter($this->counts, $matches),
        ));
    }
}
