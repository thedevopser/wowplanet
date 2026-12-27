<?php

declare(strict_types=1);

use App\Application\Player\PlayerCacheKeys;
use App\Application\Player\PlayerDataEraser;
use App\Application\Player\RememberedLoginRegistry;
use App\Http\Auth\RememberedLoginCookie;
use App\Jobs\ComputeCrossCharacterJob;
use App\Models\CharacterFavorite;
use App\Models\CharacterTask;
use App\Models\CrossCharacterData;
use App\Models\Player;
use App\Models\PlayerLogin;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Inertia\Testing\AssertableInertia as Assert;

const DELETE_URL = '/api/account/data/delete';

/**
 * @return list<string>
 */
function tablesHolding(string $bnetUserId): array
{
    $tables = DB::table('information_schema.columns')
        ->where('column_name', 'bnet_user_id')
        ->whereRaw('table_schema = current_schema()')
        ->orderBy('table_name')
        ->pluck('table_name');

    return $tables->filter(static fn (string $table): bool => DB::table($table)->where('bnet_user_id', $bnetUserId)->exists())->values()->all();
}

/**
 * A player who left something everywhere the site keeps data about an account.
 */
function playerWithData(): void
{
    test()->withSession(playerSession('42', ['battletag' => 'Lea#2187']))->get('/mon-compte')->assertOk();
    CharacterTask::factory()->create(['bnet_user_id' => '42']);
    CharacterFavorite::factory()->create(['bnet_user_id' => '42']);
    PlayerLogin::query()->create(['bnet_user_id' => '42', 'logged_in_at' => now(), 'origin' => 'account', 'trigger' => 'login']);
    foreach (['fr', 'en'] as $locale) {
        CrossCharacterData::query()->create(['bnet_user_id' => '42', 'locale' => $locale, 'data' => [], 'character_count' => 1, 'fetched_at' => now()]);
    }
    foreach (PlayerCacheKeys::for('42') as $key) {
        Cache::put($key, 'kept', 3600);
    }
}

function failAJobOfThePlayer(): void
{
    useRedisQueue();
    Cache::forget('blizzard_access_token');
    dispatch(new ComputeCrossCharacterJob('job-1', '42', [['name' => 'Thrall', 'realmSlug' => 'hyjal']], 'Lea#2187'));
    Artisan::call('queue:work', ['connection' => 'redis', '--queue' => 'imports', '--once' => true]);
}

test('a player erases everything the site keeps and leaves signed out', function (): void {
    $device = resolve(RememberedLoginRegistry::class)->remember(knownPlayer('42')->bnet_user_id, null);
    playerWithData();
    failAJobOfThePlayer();
    expect(tablesHolding('42'))->toBe(['character_favorites', 'character_tasks', 'cross_character_data', 'player_logins', 'player_visit_days', 'players', 'remembered_logins'])
        ->and(DB::table('failed_jobs')->count())->toBe(1);
    $before = Session::getId();

    $this->withCredentials()
        ->withCookie(config('session.cookie'), $before)
        ->withCookie(RememberedLoginCookie::NAME, $device->toCookie())
        ->postJson(DELETE_URL, ['confirmation' => ' lea#2187 '])
        ->assertNoContent()
        ->assertCookieExpired(RememberedLoginCookie::NAME);

    expect(tablesHolding('42'))->toBe([])
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and(array_filter(PlayerCacheKeys::for('42'), Cache::has(...)))->toBe([])
        ->and(Session::getId())->not->toBe($before)
        ->and(Session::has('bnet_user_id'))->toBeFalse();
});

test('the home page that follows says the data is gone, in the language of the page', function (string $locale, string $home, string $message): void {
    $this->withSession(playerSession('42', ['battletag' => 'Lea#2187']))
        ->postJson(DELETE_URL, ['confirmation' => 'Lea#2187'], ['X-App-Locale' => $locale])
        ->assertNoContent();

    $this->get($home)->assertInertia(fn (Assert $assert): Assert => $assert
        ->where('flash.success', $message)
        ->where('auth.isAuthenticated', false));
})->with([
    'french' => ['fr', '/', 'Vos données ont été supprimées.'],
    'english' => ['en', '/en', 'Your data has been deleted.'],
]);

test('a player without battle tag confirms with the word of the page', function (string $locale, string $word): void {
    $this->withSession(playerSession('42', ['battletag' => null]))
        ->postJson(DELETE_URL, ['confirmation' => $word], ['X-App-Locale' => $locale])
        ->assertNoContent();

    expect(Player::query()->count())->toBe(0);
})->with([['fr', 'supprimer'], ['en', 'DELETE']]);

test('a wrong confirmation erases nothing', function (array $body): void {
    playerWithData();
    $held = tablesHolding('42');

    $this->postJson(DELETE_URL, $body)->assertUnprocessable();

    expect(tablesHolding('42'))->toBe($held)
        ->and(Session::get('bnet_user_id'))->toBe('42');
})->with([
    'another tag' => [['confirmation' => 'Lea#2188']],
    'the fallback word' => [['confirmation' => 'SUPPRIMER']],
    'an empty one' => [['confirmation' => '']],
    'a list' => [['confirmation' => ['Lea#2187']]],
    'none' => [[]],
]);

test('an anonymous visitor cannot delete anything', function (): void {
    knownPlayer('42');

    $this->postJson(DELETE_URL, ['confirmation' => 'SUPPRIMER'])->assertUnauthorized();

    expect(Player::query()->count())->toBe(1);
});

test('a deletion that fails answers an error and keeps the player signed in', function (): void {
    DB::listen(static function (QueryExecuted $queryExecuted): void {
        throw_if(str_starts_with($queryExecuted->sql, 'delete from "players"'), RuntimeException::class, 'transaction failed');
    });

    $this->withSession(playerSession('42', ['battletag' => 'Lea#2187']))
        ->postJson(DELETE_URL, ['confirmation' => 'Lea#2187'])
        ->assertInternalServerError()
        ->assertCookieMissing(RememberedLoginCookie::NAME);

    expect(Player::query()->count())->toBe(1)
        ->and(Session::get('bnet_user_id'))->toBe('42')
        ->and(Session::has('success'))->toBeFalse();
});

test('another device of the deleted player is anonymous at its next request, without a message', function (): void {
    $device = resolve(RememberedLoginRegistry::class)->remember(knownPlayer('42')->bnet_user_id, null);
    resolve(PlayerDataEraser::class)->erase('42');

    $this->withSession(['bnet_user_id' => '42'])
        ->withCookie(RememberedLoginCookie::NAME, $device->toCookie())
        ->get('/mon-compte')
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->component('AccountSignInPage')
            ->where('auth.isAuthenticated', false)
            ->where('flash.success', null)
            ->where('flash.error', null));
});
