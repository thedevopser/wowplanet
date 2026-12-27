<?php

declare(strict_types=1);

use App\Application\Player\CurrentPlayer;
use App\Application\Player\PlayerVisitDayRecorded;
use App\Application\Player\VisitDayRecorder;
use App\Models\Player;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Session;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-27 10:00:00'));
    $this->recorded = [];
    Event::listen(function (PlayerVisitDayRecorded $playerVisitDayRecorded): void {
        $this->recorded[] = [$playerVisitDayRecorded->bnetUserId, $playerVisitDayRecorded->visitedOn];
    });
});

function recordVisit(): void
{
    resolve(VisitDayRecorder::class)->record(resolve(CurrentPlayer::class));
}

/**
 * @return list<string>
 */
function visitDays(string $bnetUserId = '42'): array
{
    return DB::table('player_visit_days')->where('bnet_user_id', $bnetUserId)->oldest('visited_on')->pluck('visited_on')->all();
}

test('the first visit of the day is recorded, announced and dates the last visit', function (): void {
    Session::put(playerSession('42', ['last_seen_at' => '2026-12-01 08:00:00']));

    recordVisit();

    expect(visitDays())->toBe(['2026-12-27'])
        ->and($this->recorded)->toBe([['42', '2026-12-27']])
        ->and(Player::query()->findOrFail('42')->last_seen_at->toDateTimeString())->toBe('2026-12-27 10:00:00');
});

test('a later visit of the same day writes nothing', function (): void {
    Session::put(playerSession());
    recordVisit();
    $this->travelTo(CarbonImmutable::parse('2026-12-27 18:00:00'));

    recordVisit();

    expect(visitDays())->toBe(['2026-12-27'])
        ->and($this->recorded)->toHaveCount(1)
        ->and(Player::query()->findOrFail('42')->last_seen_at->toDateTimeString())->toBe('2026-12-27 10:00:00');
});

test('the same day from another device keeps one line and is announced once', function (): void {
    Session::put(playerSession());
    recordVisit();
    Session::flush();
    Session::put(playerSession());

    recordVisit();

    expect(visitDays())->toBe(['2026-12-27'])
        ->and($this->recorded)->toHaveCount(1);
});

test('the next day in Paris is another visit day', function (): void {
    Session::put(playerSession());
    recordVisit();
    $this->travelTo(CarbonImmutable::parse('2026-12-27 23:30:00'));

    recordVisit();

    expect(visitDays())->toBe(['2026-12-27', '2026-12-28'])
        ->and($this->recorded)->toBe([['42', '2026-12-27'], ['42', '2026-12-28']]);
});

test('a second player signing in on the same session has its own visit day', function (): void {
    knownPlayer('42');
    knownPlayer('43');
    resolve(CurrentPlayer::class)->open('42', isAdmin: false);
    recordVisit();
    resolve(CurrentPlayer::class)->open('43', isAdmin: false);

    recordVisit();

    expect(visitDays('42'))->toBe(['2026-12-27'])
        ->and(visitDays('43'))->toBe(['2026-12-27']);
});

test('an anonymous visitor has no visit day', function (): void {
    recordVisit();

    expect(DB::table('player_visit_days')->count())->toBe(0)
        ->and($this->recorded)->toBe([]);
});

test('a visit day that is not committed is not announced', function (): void {
    Session::put(playerSession());

    try {
        DB::transaction(function (): never {
            recordVisit();

            throw new RuntimeException('rolled back');
        });
    } catch (RuntimeException) {
    }

    expect(visitDays())->toBe([])
        ->and($this->recorded)->toBe([]);
});
