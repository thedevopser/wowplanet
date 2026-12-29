<?php

declare(strict_types=1);

use App\Application\Player\LoginOrigin;
use App\Application\Player\LoginTrigger;
use App\Application\Player\PlayerDataEraser;
use App\Infrastructure\Blizzard\BlizzardApiClient;
use App\Models\ApplicationError;
use App\Models\PlayerLogin;
use Carbon\CarbonImmutable;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

const RETURNS_ADMIN = '12345';

const RETURNS_MARCH = 10;

const RETURNS_APRIL = 11;

beforeEach(function (): void {
    config(['services.blizzard.admin_bnet_id' => RETURNS_ADMIN]);
    $this->travelTo(CarbonImmutable::parse('2027-04-15 10:00:00', 'Europe/Paris'));
});

function visitedOn(string $bnetUserId, string ...$days): void
{
    knownPlayer($bnetUserId);

    foreach ($days as $day) {
        DB::table('player_visit_days')->insert(['bnet_user_id' => $bnetUserId, 'visited_on' => $day]);
    }
}

function loggedIn(string $bnetUserId, string $moment, LoginOrigin $loginOrigin = LoginOrigin::Database, LoginTrigger $loginTrigger = LoginTrigger::Login): void
{
    knownPlayer($bnetUserId);
    PlayerLogin::query()->create([
        'bnet_user_id' => $bnetUserId,
        'logged_in_at' => CarbonImmutable::parse($moment),
        'origin' => $loginOrigin,
        'trigger' => $loginTrigger,
    ]);
}

/**
 * Reads the page as an administrator whose visit of the day is already counted.
 *
 * @return array<string, mixed>
 */
function returnsProp(TestCase $testCase): array
{
    $returns = [];

    $testCase->withSession([...adminSession(RETURNS_ADMIN), 'player.visit_day' => '2027-04-15'])
        ->get('/admin/returns')
        ->assertOk()
        ->assertInertia(function (Assert $assert) use (&$returns): Assert {
            $returns = $assert->toArray()['props']['returns'];

            return $assert->component('AdminReturnsPage');
        });

    return $returns;
}

/**
 * @param  array<string, mixed>  $returns
 * @return array<string, int|null>
 */
function monthlyValues(array $returns, int $objective): array
{
    return array_column($returns['objectives'][$objective]['months'], 'value', 'month');
}

test('the returning accounts came at least two separate days in the month', function (): void {
    visitedOn('1', '2027-03-02', '2027-03-20');
    visitedOn('2', '2027-03-05');
    visitedOn('3', '2027-03-01', '2027-03-15', '2027-03-31');
    visitedOn('4', '2027-03-31', '2027-04-01');

    expect(monthlyValues(returnsProp($this), 0))->toMatchArray(['2027-03' => 2, '2027-04' => 0]);
});

test('the active accounts came in the ninety days that end with the month, or today', function (): void {
    visitedOn('1', '2027-01-01');
    visitedOn('2', '2027-03-31');
    visitedOn('3', '2026-12-31');
    visitedOn('4', '2027-01-16', '2027-02-01');
    visitedOn('5', '2027-01-15');

    $values = monthlyValues(returnsProp($this), 1);

    expect($values['2027-03'])->toBe(4)
        ->and($values['2027-04'])->toBe(2);
});

test('only the logins won by the database count', function (): void {
    visitedOn('1', '2027-03-01');
    loggedIn('1', '2027-03-10 12:00:00 UTC');
    loggedIn('1', '2027-03-11 12:00:00 UTC', loginTrigger: LoginTrigger::Refresh);
    loggedIn('1', '2027-03-12 12:00:00 UTC', LoginOrigin::Other);

    expect(monthlyValues(returnsProp($this), 2)['2027-03'])->toBe(1);
});

test('a login belongs to its month of Paris', function (): void {
    visitedOn('1', '2026-05-01');
    loggedIn('1', '2027-03-31 21:59:59 UTC');
    loggedIn('1', '2027-03-31 23:30:00 UTC');
    loggedIn('1', '2026-04-30 21:59:59 UTC');
    loggedIn('1', '2026-04-30 22:00:00 UTC');

    $values = monthlyValues(returnsProp($this), 2);

    expect($values['2027-03'])->toBe(1)
        ->and($values['2027-04'])->toBe(1)
        ->and($values['2026-05'])->toBe(1)
        ->and(array_sum($values))->toBe(3);
});

test('a login of today counts in the current month', function (): void {
    visitedOn('1', '2027-04-15');
    loggedIn('1', '2027-04-15 07:59:00 UTC');

    expect(monthlyValues(returnsProp($this), 2)['2027-04'])->toBe(1);
});

test('the administrator is counted nowhere, but opens the measure', function (): void {
    visitedOn(RETURNS_ADMIN, '2027-02-01', '2027-02-02', '2027-03-01', '2027-03-02');
    loggedIn(RETURNS_ADMIN, '2027-03-10 12:00:00 UTC');

    $returns = returnsProp($this);

    expect($returns['measuredSince'])->toBe('2027-02');

    foreach ([0, 1, 2] as $objective) {
        expect(array_filter(monthlyValues($returns, $objective)))->toBe([]);
    }
});

test('every account counts when no administrator is configured', function (?string $adminId): void {
    config(['services.blizzard.admin_bnet_id' => $adminId]);
    visitedOn('1', '2027-03-01', '2027-03-02');
    loggedIn('1', '2027-03-10 12:00:00 UTC');

    $returns = returnsProp($this);

    expect(array_map(fn (int $objective): ?int => monthlyValues($returns, $objective)['2027-03'], [0, 1, 2]))->toBe([1, 1, 1]);
})->with(['unset' => [null], 'empty' => ['']]);

test('an erased player leaves every month of every objective', function (): void {
    visitedOn(RETURNS_ADMIN, '2027-02-01');
    visitedOn('1', '2027-02-03', '2027-02-04', '2027-03-01', '2027-03-02', '2027-04-01', '2027-04-02');
    loggedIn('1', '2027-02-10 12:00:00 UTC');
    loggedIn('1', '2027-03-10 12:00:00 UTC');

    expect(monthlyValues(returnsProp($this), 0))->toMatchArray(['2027-02' => 1, '2027-03' => 1, '2027-04' => 1]);

    resolve(PlayerDataEraser::class)->erase('1');
    $returns = returnsProp($this);

    foreach ([0, 1, 2] as $objective) {
        expect(array_filter(monthlyValues($returns, $objective)))->toBe([]);
    }
});

test('the months before the first visit are unmeasured, the empty ones after it are worth zero', function (): void {
    visitedOn('1', '2027-02-20');

    $returns = returnsProp($this);
    $months = $returns['objectives'][0]['months'];

    expect($returns['measuredSince'])->toBe('2027-02')
        ->and(array_column($months, 'month'))->toHaveCount(12)
        ->and($months[0])->toMatchArray(['month' => '2026-05', 'status' => 'unmeasured', 'value' => null])
        ->and($months[RETURNS_MARCH])->toMatchArray(['month' => '2027-03', 'status' => 'complete', 'value' => 0])
        ->and($months[RETURNS_APRIL])->toMatchArray(['month' => '2027-04', 'status' => 'current', 'value' => 0]);
});

test('without a single visit the page only says it is empty', function (): void {
    expect(returnsProp($this))->toBe(['state' => 'empty']);
});

test('the figures are computed on every display, without a call to Blizzard', function (): void {
    $mockHandler = new MockHandler;
    app()->instance(BlizzardApiClient::class, new BlizzardApiClient(new Client(['handler' => HandlerStack::create($mockHandler)])));
    visitedOn('1', '2027-04-01');

    expect(monthlyValues(returnsProp($this), 0)['2027-04'])->toBe(0);

    visitedOn('1', '2027-04-02');

    expect(monthlyValues(returnsProp($this), 0)['2027-04'])->toBe(1)
        ->and($mockHandler->getLastRequest())->toBeNull();
});

test('a failing query makes the figures unavailable and leaves an error behind', function (): void {
    visitedOn('1', '2027-03-01');
    DB::connection()->beforeExecuting(function (string $query): void {
        throw_if(str_contains($query, 'player_logins'), QueryException::class, 'pgsql', $query, [], new PDOException('connection lost'));
    });

    expect(returnsProp($this))->toBe(['state' => 'unavailable'])
        ->and(ApplicationError::query()->sole())
        ->level->toBe('ERROR')
        ->message->toBe('Player returns could not be computed')
        ->exception_class->toBe(QueryException::class);
});

test('any other failure is not hidden behind the unavailable state', function (): void {
    DB::connection()->beforeExecuting(function (string $query): void {
        throw_if(str_contains($query, 'MIN(visited_on)'), LogicException::class, 'broken code');
    });

    $this->withoutExceptionHandling()->withSession(adminSession(RETURNS_ADMIN));

    expect(fn () => $this->get('/admin/returns'))->toThrow(LogicException::class, 'broken code');
});
