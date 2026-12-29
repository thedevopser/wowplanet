<?php

declare(strict_types=1);

namespace App\Application\Returns;

/**
 * The objectives of the returning players initiative, with the thresholds its verdict is read on.
 */
enum ReturnsObjective: string
{
    case ReturningAccounts = 'okr1';
    case ActiveAccounts = 'okr2';
    case DatabaseLogins = 'okr3';

    public function passable(): int
    {
        return match ($this) {
            self::ReturningAccounts, self::DatabaseLogins => 5,
            self::ActiveAccounts => 50,
        };
    }

    public function good(): int
    {
        return match ($this) {
            self::ReturningAccounts => 12,
            self::ActiveAccounts => 65,
            self::DatabaseLogins => 15,
        };
    }

    /**
     * @return array{value: int, on: string}|null
     */
    public function baseline(): ?array
    {
        return match ($this) {
            self::ActiveAccounts => ['value' => 42, 'on' => '2026-12-26'],
            self::ReturningAccounts, self::DatabaseLogins => null,
        };
    }

    public function reachedBy(int $value): ReachedThreshold
    {
        return match (true) {
            $value >= $this->good() => ReachedThreshold::Good,
            $value >= $this->passable() => ReachedThreshold::Passable,
            default => ReachedThreshold::Below,
        };
    }
}
