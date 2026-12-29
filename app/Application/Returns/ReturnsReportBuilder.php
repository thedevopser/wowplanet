<?php

declare(strict_types=1);

namespace App\Application\Returns;

/**
 * Turns raw monthly counts into the report of the page: what is measured, what is still
 * running, and which threshold is reached. The page recomputes none of it.
 *
 * @phpstan-type MonthlyCounts array<string, int>
 * @phpstan-type ObjectiveCounts array{okr1: MonthlyCounts, okr2: MonthlyCounts, okr3: MonthlyCounts}
 * @phpstan-type ReportMonth array{month: string, status: string, value: int|null, reached: string|null, partialWindow: bool}
 * @phpstan-type LastComplete array{value: int, delta: int|null}
 * @phpstan-type ReportObjective array{key: string, thresholds: array{passable: int, good: int}, baseline: array{value: int, on: string}|null, months: list<ReportMonth>, lastComplete: LastComplete|null}
 * @phpstan-type ReadyReport array{state: 'ready', measuredSince: string, currentMonth: string, lastCompleteMonth: string, objectives: list<ReportObjective>, milestones: list<array{month: string, label: string}>}
 */
final readonly class ReturnsReportBuilder
{
    private const int MONTH_LENGTH = 7; // @pest-mutate-ignore

    /**
     * @param  ObjectiveCounts  $counts
     * @param  list<ReturnsMilestone>  $milestones
     * @return ReadyReport
     */
    public function build(ReturnsPeriod $returnsPeriod, string $firstVisitDay, array $counts, array $milestones): array
    {
        $measuredSince = substr($firstVisitDay, 0, self::MONTH_LENGTH);
        [$lastCompleteMonth, $currentMonth] = array_slice($returnsPeriod->months(), -2);

        return [
            'state' => 'ready',
            'measuredSince' => $measuredSince,
            'currentMonth' => $currentMonth,
            'lastCompleteMonth' => $lastCompleteMonth,
            'objectives' => array_map(
                fn (ReturnsObjective $returnsObjective): array => $this->objective($returnsObjective, $returnsPeriod, $measuredSince, $counts[$returnsObjective->value]),
                ReturnsObjective::cases(),
            ),
            'milestones' => array_map(
                static fn (ReturnsMilestone $returnsMilestone): array => ['month' => $returnsMilestone->month, 'label' => $returnsMilestone->label],
                $milestones,
            ),
        ];
    }

    /**
     * @param  MonthlyCounts  $counts
     * @return ReportObjective
     */
    private function objective(ReturnsObjective $returnsObjective, ReturnsPeriod $returnsPeriod, string $measuredSince, array $counts): array
    {
        $months = array_map(
            fn (string $month): array => $this->month($returnsObjective, $returnsPeriod, $measuredSince, $month, $counts[$month] ?? 0),
            $returnsPeriod->months(),
        );

        return [
            'key' => $returnsObjective->value,
            'thresholds' => ['passable' => $returnsObjective->passable(), 'good' => $returnsObjective->good()],
            'baseline' => $returnsObjective->baseline(),
            'months' => $months,
            'lastComplete' => $this->lastComplete($months),
        ];
    }

    /**
     * @return ReportMonth
     */
    private function month(ReturnsObjective $returnsObjective, ReturnsPeriod $returnsPeriod, string $measuredSince, string $month, int $count): array
    {
        $status = match (true) {
            $month < $measuredSince => MonthStatus::Unmeasured,
            $month === $returnsPeriod->currentMonth() => MonthStatus::Current,
            default => MonthStatus::Complete,
        };
        $value = $status === MonthStatus::Unmeasured ? null : $count;

        return [
            'month' => $month,
            'status' => $status->value,
            'value' => $value,
            'reached' => $value === null ? null : $returnsObjective->reachedBy($value)->value,
            'partialWindow' => $returnsObjective === ReturnsObjective::ActiveAccounts
                && $returnsPeriod->windowOpensBefore($month, $measuredSince),
        ];
    }

    /**
     * @param  list<ReportMonth>  $months
     * @return LastComplete|null
     */
    private function lastComplete(array $months): ?array
    {
        [$previous, $last] = array_column(array_slice($months, -3, 2), 'value');

        if ($last === null) {
            return null;
        }

        return ['value' => $last, 'delta' => $previous === null ? null : $last - $previous];
    }
}
