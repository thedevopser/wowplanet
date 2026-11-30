<?php

declare(strict_types=1);

use App\Application\Services\CharacterProfileService;
use App\Application\Services\UserCharacterService;
use App\Providers\AppServiceProvider;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\Expectation;

beforeEach(function (): void {
    $auth = $this->mock(UserCharacterService::class);
    /** @var Expectation $authExp */
    $authExp = $auth->shouldReceive('isAuthenticated');
    $authExp->andReturnFalse();

    $profiles = $this->mock(CharacterProfileService::class);
    /** @var Expectation $profileExp */
    $profileExp = $profiles->shouldReceive('getProfile');
    $profileExp->andThrow(new RuntimeException('Blizzard stays out of this test'));
});

function openSheets(int $count, string $prefix = '', string $ip = '203.0.113.7'): void
{
    foreach (range(1, $count) as $sheet) {
        test()->withServerVariables(['REMOTE_ADDR' => $ip])
            ->get($prefix.'/character/hyjal/thrall')
            ->assertNotFound();
    }
}

test('an address opening more sheets than allowed within a minute is asked to slow down', function (): void {
    openSheets(AppServiceProvider::CHARACTER_PAGES_PER_MINUTE);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->get('/character/hyjal/thrall')
        ->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertInertia(fn (Assert $assert): Assert => $assert->component('TooManyRequestsPage'));
});

test('the limit is lifted once the minute has passed', function (): void {
    openSheets(AppServiceProvider::CHARACTER_PAGES_PER_MINUTE);
    $this->travel(61)->seconds();

    openSheets(1);
});

test('another address is not affected by the limit of the first', function (): void {
    openSheets(AppServiceProvider::CHARACTER_PAGES_PER_MINUTE);

    openSheets(1, ip: '198.51.100.4');
});

test('the french and english sheets count against the same limit', function (): void {
    openSheets(AppServiceProvider::CHARACTER_PAGES_PER_MINUTE / 2);
    openSheets(AppServiceProvider::CHARACTER_PAGES_PER_MINUTE / 2, prefix: '/en');

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->get('/en/character/hyjal/thrall')
        ->assertStatus(429);
});

test('only the character sheet routes sit behind the sheet limiter', function (): void {
    $throttled = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $routingRoute): bool => in_array('throttle:character-page', $routingRoute->gatherMiddleware(), true))
        ->map(fn (RoutingRoute $routingRoute): string => $routingRoute->uri())
        ->sort()
        ->values()
        ->all();

    expect($throttled)->toBe([
        'character/{realm}/{name}/{section?}/{sub?}',
        'en/character/{realm}/{name}/{section?}/{sub?}',
    ]);
});

test('a JSON client asked to slow down keeps a JSON answer', function (): void {
    openSheets(AppServiceProvider::CHARACTER_PAGES_PER_MINUTE);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->getJson('/character/hyjal/thrall')
        ->assertStatus(429)
        ->assertJsonStructure(['message']);
});

test('visitors behind the reverse proxy are told apart by their forwarded address', function (): void {
    $traefik = ['REMOTE_ADDR' => '172.18.0.2'];

    foreach (range(1, AppServiceProvider::CHARACTER_PAGES_PER_MINUTE) as $sheet) {
        $this->withServerVariables($traefik + ['HTTP_X_FORWARDED_FOR' => '203.0.113.7'])
            ->get('/character/hyjal/thrall')
            ->assertNotFound();
    }

    $this->withServerVariables($traefik + ['HTTP_X_FORWARDED_FOR' => '198.51.100.4'])
        ->get('/character/hyjal/thrall')
        ->assertNotFound();
});
