<?php

declare(strict_types=1);

use App\Application\Import\LastSuccessfulImport;
use App\Application\Import\NoSuccessfulImportException;
use App\Models\ImportHistoryEntry;

function lastSuccessfulImport(): LastSuccessfulImport
{
    return resolve(LastSuccessfulImport::class);
}

test('without any archived import there is no date to tell', function (): void {
    expect(lastSuccessfulImport()->latest())->toBeNull();
});

test('requiring the date without any archived import fails explicitly', function (): void {
    lastSuccessfulImport()->latestOrFail();
})->throws(NoSuccessfulImportException::class, "Aucun import n'a encore abouti.");

test('the date is the end of the most recent completed import', function (): void {
    ImportHistoryEntry::factory()->create(['status' => 'completed', 'started_at' => '2026-12-01 08:00:00', 'finished_at' => '2026-12-01 09:30:00']);
    ImportHistoryEntry::factory()->create(['status' => 'completed', 'started_at' => '2026-12-10 08:00:00', 'finished_at' => '2026-12-10 10:15:00']);
    ImportHistoryEntry::factory()->create(['status' => 'completed', 'started_at' => '2026-11-20 08:00:00', 'finished_at' => '2026-11-20 08:45:00']);

    expect(lastSuccessfulImport()->latest()?->toIso8601String())->toBe('2026-12-10T10:15:00+00:00')
        ->and(lastSuccessfulImport()->latestOrFail()->toIso8601String())->toBe('2026-12-10T10:15:00+00:00');
});

test('an import that failed, was cancelled or never finished does not count as a successful one', function (string $status): void {
    ImportHistoryEntry::factory()->create(['status' => 'completed', 'started_at' => '2026-12-01 08:00:00', 'finished_at' => '2026-12-01 09:30:00']);
    ImportHistoryEntry::factory()->create(['status' => $status, 'started_at' => '2026-12-15 08:00:00', 'finished_at' => '2026-12-15 09:00:00']);

    expect(lastSuccessfulImport()->latestOrFail()->toIso8601String())->toBe('2026-12-01T09:30:00+00:00');
})->with(['failed', 'cancelled', 'running', 'paused', 'pending']);

test('only unsuccessful imports leave the date unknown', function (): void {
    ImportHistoryEntry::factory()->create(['status' => 'failed']);

    expect(lastSuccessfulImport()->latest())->toBeNull();
});
