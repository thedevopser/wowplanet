<?php

declare(strict_types=1);

use App\Application\Import\NoSuccessfulImportException;
use App\Application\Services\StaticPageDates;
use App\Models\ImportHistoryEntry;
use Carbon\CarbonImmutable;

/**
 * @return array<string, string>
 */
function staticPageDates(): array
{
    return array_map(
        static fn (CarbonImmutable $date): string => $date->toIso8601String(),
        resolve(StaticPageDates::class)->lastModified(),
    );
}

beforeEach(function (): void {
    ImportHistoryEntry::factory()->create(['status' => 'completed', 'finished_at' => '2026-12-10 10:15:00']);
    $this->travelTo('2026-12-23 17:42:10');
});

test('the pages that show catalogue figures or the synchronisation date change with the last successful import', function (): void {
    expect(staticPageDates())
        ->toHaveKey('/', '2026-12-10T10:15:00+00:00')
        ->toHaveKey('/faq', '2026-12-10T10:15:00+00:00')
        ->toHaveKey('/a-propos', '2026-12-10T10:15:00+00:00');
});

test('the written pages keep the date of their last revision', function (): void {
    expect(staticPageDates())
        ->toHaveKey('/privacy', '2026-11-22T00:00:00+00:00')
        ->toHaveKey('/cgu', '2026-11-22T00:00:00+00:00')
        ->toHaveKey('/addons', '2026-11-22T00:00:00+00:00');
});

test('the live leaderboards are dated from the start of the day, the same for every generation of that day', function (): void {
    $morning = staticPageDates()['/classements-pvp'];
    $this->travelTo('2026-12-23 23:59:59');

    expect($morning)->toBe('2026-12-23T00:00:00+00:00')
        ->and(staticPageDates()['/classements-pvp'])->toBe($morning);
});

test('the pages are listed in the order of the sitemap', function (): void {
    expect(array_keys(staticPageDates()))->toBe(['/', '/privacy', '/cgu', '/faq', '/addons', '/a-propos', '/classements-pvp']);
});

test('the latest of the dates is the one that dates the pages sitemap as a whole', function (): void {
    expect(resolve(StaticPageDates::class)->latest()->toIso8601String())->toBe('2026-12-23T00:00:00+00:00');
});

test('without any successful import the pages cannot be dated', function (): void {
    ImportHistoryEntry::query()->delete();

    resolve(StaticPageDates::class)->lastModified();
})->throws(NoSuccessfulImportException::class);
