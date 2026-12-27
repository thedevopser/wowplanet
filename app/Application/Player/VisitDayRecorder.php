<?php

declare(strict_types=1);

namespace App\Application\Player;

use App\Domain\Services\ParisCalendar;
use App\Models\Player;
use DateTimeImmutable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\ConnectionInterface;
use Psr\Clock\ClockInterface;

/**
 * Keeps one line per player and per calendar day of Paris. The session remembers the day, so
 * that the other pages of the day write nothing.
 */
final readonly class VisitDayRecorder
{
    private const string TABLE = 'player_visit_days';

    public function __construct(
        private ParisCalendar $parisCalendar,
        private ClockInterface $clock,
        private ConnectionInterface $connection,
        private Dispatcher $dispatcher,
    ) {}

    public function record(CurrentPlayer $currentPlayer): void
    {
        $bnetUserId = $currentPlayer->id();

        if ($bnetUserId === null) {
            return;
        }

        $now = $this->clock->now();
        $day = $this->parisCalendar->dayOf($now);

        if ($currentPlayer->lastVisitDay() === $day) {
            return;
        }

        $this->connection->transaction(fn () => $this->write($bnetUserId, $day, $now));
        $currentPlayer->rememberVisitDay($day);
    }

    private function write(string $bnetUserId, string $day, DateTimeImmutable $now): void
    {
        $created = $this->connection->table(self::TABLE)->insertOrIgnore(['bnet_user_id' => $bnetUserId, 'visited_on' => $day]);
        Player::query()->whereKey($bnetUserId)->update(['last_seen_at' => $now]);

        if ($created === 1) {
            $this->dispatcher->dispatch(new PlayerVisitDayRecorded($bnetUserId, $day));
        }
    }
}
