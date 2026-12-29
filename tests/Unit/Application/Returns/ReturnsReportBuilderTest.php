<?php

declare(strict_types=1);

use App\Application\Returns\ReturnsMilestone;
use App\Application\Returns\ReturnsPeriod;
use App\Application\Returns\ReturnsReportBuilder;

/**
 * @param  array{okr1?: array<string, int>, okr2?: array<string, int>, okr3?: array<string, int>}  $counts
 * @param  list<ReturnsMilestone>  $milestones
 * @return array<string, mixed>
 */
function returnsReport(string $firstVisitDay, array $counts = [], string $today = '2027-04-15', array $milestones = []): array
{
    return (new ReturnsReportBuilder)->build(
        new ReturnsPeriod($today),
        $firstVisitDay,
        [...['okr1' => [], 'okr2' => [], 'okr3' => []], ...$counts],
        $milestones,
    );
}

test('the report names its period and keeps the three objectives in order', function (): void {
    $report = returnsReport('2027-02-10');

    expect($report['state'])->toBe('ready')
        ->and($report['measuredSince'])->toBe('2027-02')
        ->and($report['currentMonth'])->toBe('2027-04')
        ->and($report['lastCompleteMonth'])->toBe('2027-03')
        ->and(array_column($report['objectives'], 'key'))->toBe(['okr1', 'okr2', 'okr3'])
        ->and($report['objectives'][0]['thresholds'])->toBe(['passable' => 5, 'good' => 12])
        ->and($report['objectives'][0]['baseline'])->toBeNull()
        ->and($report['objectives'][1]['baseline'])->toBe(['value' => 42, 'on' => '2026-12-26']);
});

test('a month before the first visit is unmeasured, a measured month without a line is worth zero', function (): void {
    $months = returnsReport('2027-02-10', ['okr1' => ['2027-03' => 7, '2027-04' => 2]])['objectives'][0]['months'];

    expect($months)->toHaveCount(12)
        ->and($months[0])->toBe(['month' => '2026-05', 'status' => 'unmeasured', 'value' => null, 'reached' => null, 'partialWindow' => false])
        ->and($months[8]['status'])->toBe('unmeasured')
        ->and($months[9])->toBe(['month' => '2027-02', 'status' => 'complete', 'value' => 0, 'reached' => 'below', 'partialWindow' => false])
        ->and($months[10])->toBe(['month' => '2027-03', 'status' => 'complete', 'value' => 7, 'reached' => 'passable', 'partialWindow' => false])
        ->and($months[11])->toBe(['month' => '2027-04', 'status' => 'current', 'value' => 2, 'reached' => 'below', 'partialWindow' => false]);
});

test('every month is measured once the first visit is older than the period', function (): void {
    $statuses = array_column(returnsReport('2025-01-01')['objectives'][0]['months'], 'status');

    expect($statuses)->toBe([...array_fill(0, 11, 'complete'), 'current']);
});

test('the last complete month is compared with the one before it, never with the current one', function (): void {
    $report = returnsReport('2027-02-10', ['okr1' => ['2027-02' => 9, '2027-03' => 7, '2027-04' => 30]]);

    expect($report['objectives'][0]['lastComplete'])->toBe(['value' => 7, 'delta' => -2]);
});

test('the first complete month has no variation', function (): void {
    $report = returnsReport('2027-03-31', ['okr1' => ['2027-03' => 1]]);

    expect($report['objectives'][0]['lastComplete'])->toBe(['value' => 1, 'delta' => null]);
});

test('no objective has a last complete month while the first one is still running', function (): void {
    $report = returnsReport('2027-04-01', ['okr1' => ['2027-04' => 1]]);

    expect(array_column($report['objectives'], 'lastComplete'))->toBe([null, null, null]);
});

test('only the active accounts signal a window opened before the measure', function (): void {
    $objectives = returnsReport('2027-01-20', today: '2027-05-10')['objectives'];
    $partial = static fn (array $objective): array => array_column($objective['months'], 'partialWindow', 'month');

    expect($partial($objectives[1]))->toMatchArray(['2027-01' => true, '2027-02' => true, '2027-03' => false, '2027-04' => false, '2027-05' => false])
        ->and($partial($objectives[0]))->not->toContain(true)
        ->and($partial($objectives[2]))->not->toContain(true);
});

test('the milestones follow the report as declared', function (): void {
    $report = returnsReport('2027-02-10', milestones: [new ReturnsMilestone('2027-03', 'admin.returns.milestone.missing')]);

    expect($report['milestones'])->toBe([['month' => '2027-03', 'label' => 'admin.returns.milestone.missing']])
        ->and(returnsReport('2027-02-10')['milestones'])->toBe([]);
});
