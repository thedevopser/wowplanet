<?php

declare(strict_types=1);

use App\Application\Expansion\ReclassificationAnnouncement;
use App\Models\ExpansionReclassification;

beforeEach(function (): void {
    $this->travelTo('2027-01-02 10:12:00');
});

function announcedReclassification(): int
{
    return ExpansionReclassification::query()->create(['evidence_fingerprint' => str_repeat('0', 64), 'elements' => 1])->id;
}

function announcement(): ReclassificationAnnouncement
{
    return resolve(ReclassificationAnnouncement::class);
}

test('nothing is announced before any reclassification', function (): void {
    expect(announcement()->notice(null))->toBeNull()
        ->and(announcement()->isInForce())->toBeFalse();
});

test('a reclassification is announced for less than 14 days, and stays in force after them', function (string $now, bool $isAnnounced): void {
    $id = announcedReclassification();
    $this->travelTo($now);

    expect(announcement()->notice(null))->toBe($isAnnounced ? ['id' => $id] : null)
        ->and(announcement()->isInForce())->toBeTrue();
})->with([
    'just applied' => ['2027-01-02 10:12:00', true],
    '13 days later' => ['2027-01-15 10:12:00', true],
    'one second before 14 days' => ['2027-01-16 10:11:59', true],
    '14 days later' => ['2027-01-16 10:12:00', false],
]);

test('a dismissed notice stays away until the next reclassification', function (): void {
    $dismissed = announcedReclassification();

    expect(announcement()->notice((string) $dismissed))->toBeNull();

    $next = announcedReclassification();

    expect(announcement()->notice((string) $dismissed))->toBe(['id' => $next]);
});

test('undoing the last reclassification takes the notice away, and leaves the previous one in force', function (): void {
    $first = announcedReclassification();
    $second = announcedReclassification();

    ExpansionReclassification::query()->whereKey($second)->update(['undone_at' => now()]);

    expect(announcement()->notice(null))->toBeNull()
        ->and(announcement()->isInForce())->toBeTrue();

    ExpansionReclassification::query()->whereKey($first)->update(['undone_at' => now()]);

    expect(announcement()->isInForce())->toBeFalse();
});
