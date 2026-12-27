<?php

declare(strict_types=1);

use App\Application\Player\PlayerCacheKeys;
use App\Application\Player\PlayerDataEraser;
use App\Jobs\ComputeCrossCharacterJob;
use App\Models\CharacterFavorite;
use App\Models\Player;
use App\Models\RememberedLogin;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * @param  array<string, string|array<string, string|null>>  $payload
 */
function failedJobWith(array|string $payload): string
{
    $uuid = fake()->uuid();
    DB::table('failed_jobs')->insert([
        'uuid' => $uuid,
        'connection' => 'redis',
        'queue' => 'imports',
        'payload' => is_string($payload) ? $payload : json_encode($payload),
        'exception' => 'boom',
    ]);

    return $uuid;
}

function failedJobOf(?string $owner): string
{
    return failedJobWith(['displayName' => ComputeCrossCharacterJob::class, 'described' => ['label' => 'x', 'account' => 'Lea#2187', 'owner' => $owner]]);
}

test('it erases the player and everything that depends on it, and no one else', function (): void {
    foreach (['42', '43'] as $bnetUserId) {
        knownPlayer($bnetUserId);
        CharacterFavorite::factory()->create(['bnet_user_id' => $bnetUserId]);
        RememberedLogin::factory()->create(['bnet_user_id' => $bnetUserId]);
    }

    resolve(PlayerDataEraser::class)->erase('42');

    expect(Player::query()->pluck('bnet_user_id')->all())->toBe(['43'])
        ->and(CharacterFavorite::query()->pluck('bnet_user_id')->all())->toBe(['43'])
        ->and(RememberedLogin::query()->pluck('bnet_user_id')->all())->toBe(['43']);
});

test('it erases the failed jobs the player owns and leaves the others', function (): void {
    knownPlayer('42');
    failedJobOf('42');
    $kept = [
        failedJobOf('421'),
        failedJobOf(null),
        failedJobWith('unreadable "owner":'),
        failedJobWith(['displayName' => 'Import', 'data' => "a private\0property"]),
        failedJobWith(['data' => ['owner' => '42']]),
    ];

    resolve(PlayerDataEraser::class)->erase('42');

    expect(DB::table('failed_jobs')->pluck('uuid')->all())->toEqualCanonicalizing($kept);
});

test('it empties every cache key of the player and leaves the other players theirs', function (): void {
    knownPlayer('42');
    foreach ([...PlayerCacheKeys::for('42'), ...PlayerCacheKeys::for('43')] as $key) {
        Cache::put($key, 'kept', 3600);
    }

    resolve(PlayerDataEraser::class)->erase('42');

    expect(array_filter(PlayerCacheKeys::for('42'), Cache::has(...)))->toBe([])
        ->and(array_filter(PlayerCacheKeys::for('43'), Cache::has(...)))->toBe(PlayerCacheKeys::for('43'));
});

test('a transaction that fails erases nothing, cache included', function (): void {
    knownPlayer('42');
    failedJobOf('42');
    Cache::put(PlayerCacheKeys::for('42')[0], 'kept', 3600);
    DB::listen(static function (QueryExecuted $queryExecuted): void {
        throw_if(str_starts_with($queryExecuted->sql, 'delete from "players"'), RuntimeException::class, 'deletion refused');
    });

    expect(fn () => resolve(PlayerDataEraser::class)->erase('42'))->toThrow(RuntimeException::class, 'deletion refused')
        ->and(Player::query()->count())->toBe(1)
        ->and(DB::table('failed_jobs')->count())->toBe(1)
        ->and(Cache::has(PlayerCacheKeys::for('42')[0]))->toBeTrue();
});

test('a cache that fails keeps the deletion and logs the error', function (): void {
    knownPlayer('42');
    Log::spy();
    $cache = Mockery::mock(Repository::class);
    $cache->allows('deleteMultiple')->andThrow(new RuntimeException('Redis is down'));
    app()->instance(Repository::class, $cache);

    resolve(PlayerDataEraser::class)->erase('42');

    expect(Player::query()->count())->toBe(0);
    Log::shouldHaveReceived('error')->once()->with('Player cache not erased', ['error' => 'Redis is down']);
});
