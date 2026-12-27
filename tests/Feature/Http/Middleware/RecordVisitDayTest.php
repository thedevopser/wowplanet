<?php

declare(strict_types=1);

use App\Application\Player\PlayerVisitDayRecorded;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

beforeEach(function (): void {
    Event::fake([PlayerVisitDayRecorded::class]);
});

test('several pages of an identified player on the same day make one visit day', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-27 10:00:00'));
    $this->withSession(playerSession());

    $this->get('/faq')->assertOk();
    $this->get('/mon-compte')->assertOk();
    $this->get('/en/my-account/score')->assertOk();

    expect(DB::table('player_visit_days')->get()->map(fn (stdClass $row): array => (array) $row)->all())
        ->toBe([['bnet_user_id' => '42', 'visited_on' => '2026-12-27']]);
    Event::assertDispatchedTimes(PlayerVisitDayRecorded::class, 1);
});

test('a visit in the last evening of the year in UTC counts for the first of January in Paris', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-31 23:30:00'));

    $this->withSession(playerSession())->get('/faq')->assertOk();

    expect(DB::table('player_visit_days')->value('visited_on'))->toBe('2027-01-01');
    Event::assertDispatched(fn (PlayerVisitDayRecorded $playerVisitDayRecorded): bool => $playerVisitDayRecorded->bnetUserId === '42'
        && $playerVisitDayRecorded->visitedOn === '2027-01-01');
});

test('a request that is not a page visit counts no visit day', function (string $method, string $url): void {
    $this->withSession(playerSession())->call($method, $url);

    expect(DB::table('player_visit_days')->count())->toBe(0);
    Event::assertNotDispatched(PlayerVisitDayRecorded::class);
})->with([
    'api call' => ['GET', '/api/tasks'],
    'api post' => ['POST', '/api/auth/logout'],
    'post on a page' => ['POST', '/faq'],
    'head on a page' => ['HEAD', '/faq'],
]);

test('an anonymous visitor counts no visit day', function (): void {
    $this->get('/faq')->assertOk();

    expect(DB::table('player_visit_days')->count())->toBe(0);
});
