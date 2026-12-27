<?php

declare(strict_types=1);

use App\Application\Player\PlayerCacheKeys;
use App\Application\Services\AccountScoreService;
use App\Application\Services\AccountTodoService;
use App\Application\Services\CharacterProfileService;
use App\Application\Services\CrossCharacterService;
use App\Application\Services\TaleboundAccountService;
use App\Application\Services\UserCharacterService;
use App\Application\Services\WeeklyActivityService;
use App\Infrastructure\Blizzard\BlizzardApiClient;
use App\Infrastructure\Blizzard\Responses\ResponsePayload;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Session;

const CACHED_PLAYER = '987654321';

/**
 * Two characters that all fail to load: the first call keeps a progress, the second a result.
 */
function cachedPlayerSignsIn(): void
{
    Session::put(playerSession(CACHED_PLAYER, ['blizzard_token' => 'token', 'blizzard_token_expires_at' => now()->addDay()]));

    $characters = array_map(static fn (string $name): array => ['name' => $name, 'realm' => 'Hyjal', 'realmSlug' => 'hyjal', 'level' => 90, 'classId' => 7], ['Thrall', 'Jaina']);
    $userCharacters = test()->mock(UserCharacterService::class);
    $userCharacters->allows('isAuthenticated')->andReturnTrue();
    $userCharacters->allows('getUserCharacters')->andReturn($characters);
    $userCharacters->allows('getUserCharactersWithoutAvatars')->andReturn([]);
    test()->mock(CharacterProfileService::class)->allows('getProfile')->andThrow(new RuntimeException('Blizzard 503'));

    $client = test()->mock(BlizzardApiClient::class);
    $client->allows('getWithUserToken')->andReturnUsing(static fn (string $endpoint): ResponsePayload => ResponsePayload::forEndpoint($endpoint, []));
    $client->allows('getCurrentMythicDungeons')->andReturn([]);
}

test('every cache key written for a player is one that the deletion erases', function (Closure $write, int $expected): void {
    Queue::fake();
    cachedPlayerSignsIn();
    $written = [];
    Event::listen(KeyWritten::class, function (KeyWritten $keyWritten) use (&$written): void {
        if (str_contains($keyWritten->key, CACHED_PLAYER)) {
            $written[] = $keyWritten->key;
        }
    });

    foreach (['fr', 'en'] as $locale) {
        app()->setLocale($locale);
        $write();
    }

    $written = array_values(array_unique($written));

    expect($written)->toHaveCount($expected)
        ->and(array_diff($written, PlayerCacheKeys::for(CACHED_PLAYER)))->toBe([]);
})->with([
    'talebound' => [fn () => resolve(TaleboundAccountService::class)->get(), 2],
    'the week waited for' => [fn () => resolve(WeeklyActivityService::class)->getOrCompute('Lea#2187'), 2],
    'the week computed' => [fn () => resolve(WeeklyActivityService::class)->computeAndStore(CACHED_PLAYER, [], now()->toDateTimeImmutable()), 2],
    'the score and its progress' => [fn () => resolve(AccountScoreService::class)->getOrCompute(), 2],
    'the to-do list' => [function (): void {
        Cache::flush();
        test()->mock(CrossCharacterService::class, function ($mock): void {
            $mock->allows('getStoredResult')->andReturnNull();
            $mock->allows('compute')->andReturn(['status' => 'computing', 'jobId' => 'job-1']);
        });
        $todo = resolve(AccountTodoService::class);
        $todo->getOrCompute('Lea#2187');
        $todo->getOrCompute('Lea#2187');
    }, 3],
]);
