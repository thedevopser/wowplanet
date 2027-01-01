<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Models\ExpansionReclassification;
use Carbon\CarbonImmutable;
use Psr\Clock\ClockInterface;

/**
 * What the players are told of a reclassification: a notice for a few days about the last one, and
 * an explanation in the FAQ as long as any of them is in force. Read from the database, never
 * cached, so that an undo takes the notice away at once.
 */
final readonly class ReclassificationAnnouncement
{
    public const string COOKIE = 'wowplanet-expansion-notice';

    // @pest-mutate-ignore
    private const int NOTICE_DAYS = 14;

    public function __construct(private ClockInterface $clock) {}

    /**
     * @return array{id: int}|null
     */
    public function notice(?string $dismissedId): ?array
    {
        $latest = ExpansionReclassification::query()->latest('id')->first();

        if (! $latest instanceof ExpansionReclassification || ! $this->isAnnounced($latest)) {
            return null;
        }

        return $dismissedId === (string) $latest->id ? null : ['id' => $latest->id];
    }

    public function isInForce(): bool
    {
        return ExpansionReclassification::query()->whereNull('undone_at')->exists();
    }

    private function isAnnounced(ExpansionReclassification $expansionReclassification): bool
    {
        $oldestAnnounced = CarbonImmutable::instance($this->clock->now())->subDays(self::NOTICE_DAYS);

        return $expansionReclassification->undone_at === null && $expansionReclassification->created_at->greaterThan($oldestAnnounced);
    }
}
