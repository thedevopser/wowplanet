<?php

declare(strict_types=1);

use App\Application\Player\CurrentPlayer;
use App\Application\Player\RememberedLoginRegistry;
use App\Application\Services\CrossCharacterService;
use App\Application\Services\UserCharacterService;
use App\Http\Auth\RememberedLoginCookie;
use App\Models\RememberedLogin;
use Illuminate\Support\Facades\Session;
use Mockery\Expectation;

test('the auth state is no longer served by a dedicated endpoint', function (): void {
    $this->getJson('/api/auth/status')->assertNotFound();
});

test('logging out empties the session, forgets the device and leaves the other ones', function (): void {
    knownPlayer('42');
    $registry = resolve(RememberedLoginRegistry::class);
    $device = $registry->remember('42', null);
    $elsewhere = $registry->remember('42', null);
    $this->withSession([...adminSession('42'), 'url.intended' => '/mon-compte/score']);
    $before = Session::getId();

    $this->withCredentials()
        ->withCookie(config('session.cookie'), $before)
        ->withCookie(RememberedLoginCookie::NAME, $device->toCookie())
        ->postJson('/api/auth/logout')
        ->assertOk()
        ->assertCookieExpired(RememberedLoginCookie::NAME);

    expect(RememberedLogin::query()->sole()->selector)->toBe($elsewhere->selector)
        ->and(Session::getId())->not->toBe($before)
        ->and(Session::has('bnet_user_id'))->toBeFalse()
        ->and(Session::has('is_admin'))->toBeFalse()
        ->and(Session::has('url.intended'))->toBeFalse()
        ->and(resolve(CurrentPlayer::class)->isIdentified())->toBeFalse();
});

test('logging out of a device that is not remembered still empties the session', function (): void {
    $this->withSession(playerSession())
        ->postJson('/api/auth/logout')
        ->assertOk()
        ->assertCookieExpired(RememberedLoginCookie::NAME);

    expect(Session::has('bnet_user_id'))->toBeFalse();
});

test('index returns 401 when not authenticated', function (): void {
    $mock = $this->mock(UserCharacterService::class);
    /** @var Expectation $exp */
    $exp = $mock->shouldReceive('isAuthenticated');
    $exp->once()->andReturn(false);

    $this->getJson('/api/user/characters')->assertUnauthorized();
});

test('class icons returns json structure', function (): void {
    $mock = $this->mock(UserCharacterService::class);
    /** @var Expectation $exp */
    $exp = $mock->shouldReceive('getClassIcons');
    $exp->once()->andReturn([
        1 => 'https://example.com/warrior.jpg',
        2 => 'https://example.com/paladin.jpg',
    ]);

    $this->getJson('/api/class-icons')
        ->assertOk()
        ->assertJsonCount(2);
});

test('index returns characters when authenticated', function (): void {
    $mock = $this->mock(UserCharacterService::class);
    $mock->shouldReceive('isAuthenticated')->once()->andReturn(true);
    $mock->shouldReceive('getUserCharacters')->once()->andReturn([
        ['name' => 'Thrall', 'realm' => 'Hyjal'],
        ['name' => 'Jaina', 'realm' => 'Archimonde'],
    ]);

    $this->getJson('/api/user/characters')
        ->assertOk()
        ->assertJsonCount(2);
});

test('index returns 500 when service throws exception', function (): void {
    $mock = $this->mock(UserCharacterService::class);
    $mock->shouldReceive('isAuthenticated')->once()->andReturn(true);
    $mock->shouldReceive('getUserCharacters')->once()->andThrow(new Exception('API timeout'));

    $this->getJson('/api/user/characters')
        ->assertStatus(500)
        ->assertJson(['error' => 'Failed to fetch characters']);
});

test('class icons returns 500 when service throws exception', function (): void {
    $mock = $this->mock(UserCharacterService::class);
    $mock->shouldReceive('getClassIcons')->once()->andThrow(new Exception('Cache error'));

    $this->getJson('/api/class-icons')
        ->assertStatus(500);
});

test('the account computation is queued under the BattleTag of the session', function (): void {
    $mock = $this->mock(CrossCharacterService::class);
    $mock->shouldReceive('compute')->once()->with('Thrall#1234')->andReturn(['status' => 'computing', 'jobId' => 'job-1']);

    $this->withSession(playerSession('42', ['battletag' => 'Thrall#1234']))
        ->getJson('/api/account/cross-character')
        ->assertOk()
        ->assertExactJson(['status' => 'computing', 'jobId' => 'job-1']);
});

test('the account computation gets no BattleTag from a session that lost it', function (): void {
    $mock = $this->mock(CrossCharacterService::class);
    $mock->shouldReceive('compute')->once()->with('')->andReturn(['status' => 'unauthenticated']);

    $this->getJson('/api/account/cross-character')->assertUnauthorized();
});
