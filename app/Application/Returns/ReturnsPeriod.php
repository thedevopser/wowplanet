<?php

declare(strict_types=1);

namespace App\Application\Returns;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * The twelve months that end with the current one, and the ninety-day window each of them closes.
 * Days are written `Y-m-d` and months `Y-m`, both in the calendar of Paris.
 */
final readonly class ReturnsPeriod
{
    private const int PREVIOUS_MONTHS = 11; // @pest-mutate-ignore

    private const int WINDOW_DAYS = 90; // @pest-mutate-ignore

    private const string DAY_FORMAT = 'Y-m-d';

    private const string MONTH_FORMAT = 'Y-m';

    private const string FIRST_DAY_SUFFIX = '-01';

    /**
     * @throws InvalidArgumentException
     */
    public function __construct(public string $today)
    {
        $day = DateTimeImmutable::createFromFormat('!'.self::DAY_FORMAT, $today);

        throw_unless(
            $day instanceof DateTimeImmutable && $day->format(self::DAY_FORMAT) === $today,
            InvalidArgumentException::class,
            sprintf('"%s" is not a calendar day.', $today),
        );
    }

    /**
     * @return list<string>
     */
    public function months(): array
    {
        $currentMonth = new DateTimeImmutable($this->firstDayOf($this->currentMonth()));

        return array_map(
            static fn (int $monthsAgo): string => $currentMonth->modify(sprintf('-%d months', $monthsAgo))->format(self::MONTH_FORMAT),
            range(self::PREVIOUS_MONTHS, 0),
        );
    }

    public function currentMonth(): string
    {
        return new DateTimeImmutable($this->today)->format(self::MONTH_FORMAT);
    }

    public function firstDay(): string
    {
        return $this->firstDayOf($this->months()[0]);
    }

    public function windowOpensBefore(string $month, string $otherMonth): bool
    {
        return $this->windowStart($month) < $this->firstDayOf($otherMonth);
    }

    public function windowStart(string $month): string
    {
        return new DateTimeImmutable($this->windowEnd($month))
            ->modify(sprintf('-%d days', self::WINDOW_DAYS - 1))
            ->format(self::DAY_FORMAT);
    }

    public function windowEnd(string $month): string
    {
        if ($month === $this->currentMonth()) {
            return $this->today;
        }

        return new DateTimeImmutable($this->firstDayOf($month))->modify('last day of this month')->format(self::DAY_FORMAT);
    }

    private function firstDayOf(string $month): string
    {
        return $month.self::FIRST_DAY_SUFFIX;
    }
}
