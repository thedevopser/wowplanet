<?php

declare(strict_types=1);

namespace App\Domain\Services;

use DateTimeImmutable;
use DateTimeZone;

/**
 * The calendar day of the players, which is the one of Paris whatever the zone of the server.
 */
final readonly class ParisCalendar
{
    private const string TIMEZONE = 'Europe/Paris';

    private const string DAY_FORMAT = 'Y-m-d';

    public function dayOf(DateTimeImmutable $moment): string
    {
        return $moment->setTimezone(new DateTimeZone(self::TIMEZONE))->format(self::DAY_FORMAT);
    }
}
