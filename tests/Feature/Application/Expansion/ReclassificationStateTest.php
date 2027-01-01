<?php

declare(strict_types=1);

use App\Application\Expansion\ReclassificationState;
use App\Application\Import\CurrentImport;
use App\Models\ExpansionReclassification;
use App\Models\ExpansionReport;

beforeEach(function (): void {
    $this->evidenceDirectory = useTestExpansionEvidence();
    writeTestEvidence($this->evidenceDirectory, ['quest' => "1,0,client,1.14.4.51829\n"]);
});

afterEach(function (): void {
    removeDirectory($this->evidenceDirectory);
});

function reportMadeAt(string $time): void
{
    ExpansionReport::query()->create(['evidence_fingerprint' => str_repeat('0', 64)])
        ->forceFill(['created_at' => '2027-01-02 '.$time])->save();
}

function reclassificationAt(string $applied, ?string $undone = null): ExpansionReclassification
{
    $reclassification = ExpansionReclassification::query()->create(['evidence_fingerprint' => str_repeat('0', 64), 'elements' => 5]);
    $reclassification->forceFill([
        'created_at' => '2027-01-02 '.$applied,
        'undone_at' => $undone === null ? null : '2027-01-02 '.$undone,
    ])->save();

    return $reclassification;
}

test('a report holds until the catalogue it read changes', function (array $reclassifications, bool $isStale): void {
    reportMadeAt('10:00:00');

    foreach ($reclassifications as $moments) {
        reclassificationAt(...$moments);
    }

    expect(resolve(ReclassificationState::class)->read()['reportStale'])->toBe($isStale);
})->with([
    'nothing applied' => [[], false],
    'applied after' => [[['10:00:01']], true],
    'applied in the same second' => [[['10:00:00']], true],
    'applied before' => [[['09:59:59']], false],
    'applied and undone before' => [[['09:58:00', '09:59:59']], false],
    'applied before, undone in the same second' => [[['09:59:59', '10:00:00']], true],
    'applied before, undone after' => [[['09:59:59', '10:00:01']], true],
    'applied in the same second, undone after' => [[['10:00:00', '10:01:00']], false],
    'applied and undone after' => [[['10:00:01', '10:01:00']], false],
    'an earlier one undone after, the last undone too' => [[['09:59:00', '10:01:00'], ['10:02:00', '10:03:00']], true],
]);

test('only the last report counts', function (): void {
    reportMadeAt('10:00:00');
    reclassificationAt('10:01:00');

    expect(resolve(ReclassificationState::class)->read()['reportStale'])->toBeTrue();

    reportMadeAt('10:02:00');

    expect(resolve(ReclassificationState::class)->read()['reportStale'])->toBeFalse();
});

test('without a report, none is stale', function (): void {
    reclassificationAt('10:01:00');

    expect(resolve(ReclassificationState::class)->read()['reportStale'])->toBeFalse();
});

test('the last reclassification alone is told, and can be undone while it is in force', function (): void {
    $state = resolve(ReclassificationState::class);

    expect($state->read())->toMatchArray(['latest' => null, 'canUndo' => false]);

    reclassificationAt('10:00:00');
    $last = reclassificationAt('10:01:00');

    expect($state->read())->toMatchArray([
        'latest' => ['id' => $last->id, 'createdAt' => '2027-01-02T10:01:00+00:00', 'elements' => 5, 'undoneAt' => null],
        'canUndo' => true,
    ]);

    $last->forceFill(['undone_at' => '2027-01-02 10:02:00'])->save();

    expect($state->read())->toMatchArray([
        'latest' => ['id' => $last->id, 'createdAt' => '2027-01-02T10:01:00+00:00', 'elements' => 5, 'undoneAt' => '2027-01-02T10:02:00+00:00'],
        'canUndo' => false,
    ]);
});

test('the first refusal to expect is announced, a running import before the rest', function (): void {
    $state = resolve(ReclassificationState::class);

    expect($state->read())->toMatchArray(['refusal' => ['reason' => 'report_missing', 'file' => null], 'importRunning' => false]);

    resolve(CurrentImport::class)->mark('job-1', now()->getTimestamp());

    expect($state->read())->toMatchArray(['refusal' => ['reason' => 'import_running', 'file' => null], 'importRunning' => true]);
});
