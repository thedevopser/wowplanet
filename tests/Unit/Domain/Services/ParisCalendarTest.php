<?php

declare(strict_types=1);

use App\Domain\Services\ParisCalendar;

test('a moment belongs to the calendar day of Paris', function (string $moment, string $day): void {
    expect((new ParisCalendar)->dayOf(new DateTimeImmutable($moment)))->toBe($day);
})->with([
    'winter, one hour ahead of UTC' => ['2026-12-31 23:30:00 UTC', '2027-01-01'],
    'winter, just before midnight in Paris' => ['2026-12-31 22:59:59 UTC', '2026-12-31'],
    'summer, two hours ahead of UTC' => ['2026-07-14 22:00:00 UTC', '2026-07-15'],
    'summer, just before midnight in Paris' => ['2026-07-14 21:59:59 UTC', '2026-07-14'],
    'a moment given in another zone' => ['2026-12-31 18:30:00 America/New_York', '2027-01-01'],
]);
