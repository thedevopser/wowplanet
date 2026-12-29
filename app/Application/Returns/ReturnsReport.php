<?php

declare(strict_types=1);

namespace App\Application\Returns;

use App\Domain\Services\ParisCalendar;
use Psr\Clock\ClockInterface;

/**
 * Whether players come back, measured anew at each reading: a cached figure would outlive the
 * deletion of a player it counts.
 *
 * @phpstan-import-type ReadyReport from ReturnsReportBuilder
 */
final readonly class ReturnsReport
{
    public function __construct(
        private ReturnsQueries $returnsQueries,
        private ReturnsReportBuilder $returnsReportBuilder,
        private ParisCalendar $parisCalendar,
        private ClockInterface $clock,
    ) {}

    /**
     * @return ReadyReport|array{state: 'empty'}
     */
    public function measure(): array
    {
        $firstVisitDay = $this->returnsQueries->firstVisitDay();

        if ($firstVisitDay === null) {
            return ['state' => 'empty'];
        }

        $returnsPeriod = new ReturnsPeriod($this->parisCalendar->dayOf($this->clock->now()));
        $adminId = $this->adminId();

        return $this->returnsReportBuilder->build($returnsPeriod, $firstVisitDay, [
            ReturnsObjective::ReturningAccounts->value => $this->returnsQueries->returningAccounts($returnsPeriod, $adminId),
            ReturnsObjective::ActiveAccounts->value => $this->returnsQueries->activeAccounts($returnsPeriod, $adminId),
            ReturnsObjective::DatabaseLogins->value => $this->returnsQueries->databaseLogins($returnsPeriod, $adminId),
        ], ReturnsMilestone::declared());
    }

    private function adminId(): string
    {
        $adminId = config('services.blizzard.admin_bnet_id');

        return is_string($adminId) ? $adminId : '';
    }
}
