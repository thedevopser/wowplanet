<?php

declare(strict_types=1);

use App\Application\Player\RememberedCredential;
use App\Application\Player\RememberedLoginRegistry;
use App\Http\Auth\RememberedLoginCookie;
use App\Models\RememberedLogin;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Session;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-27 10:00:00'));
    config(['services.blizzard.admin_bnet_id' => '42']);
});

function rememberedDevice(string $bnetUserId = '42'): RememberedCredential
{
    knownPlayer($bnetUserId, ['battletag' => 'Thrall#1234']);

    return resolve(RememberedLoginRegistry::class)->remember($bnetUserId, null);
}

test('a session without identity finds the player of the remembered device, without a message nor admin rights', function (): void {
    $credential = rememberedDevice();

    $this->withCookie(RememberedLoginCookie::NAME, $credential->toCookie())
        ->get('/faq')
        ->assertOk()
        ->assertCookieMissing(RememberedLoginCookie::NAME)
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->where('auth.isAuthenticated', true)
            ->where('auth.battletag', 'Thrall#1234')
            ->where('auth.isAdmin', false)
            ->where('auth.rememberedDevice', true)
            ->where('flash.success', null)
            ->where('flash.error', null));

    expect(RememberedLogin::query()->sole()->last_used_at?->toDateTimeString())->toBe('2026-12-27 10:00:00');
});

test('the admin panel stays closed to a restored administrator', function (): void {
    $credential = rememberedDevice();

    $this->withCookie(RememberedLoginCookie::NAME, $credential->toCookie())->get('/admin')->assertRedirect('/');
    $this->withCredentials()->withCookie(RememberedLoginCookie::NAME, $credential->toCookie())->getJson('/api/admin/status')->assertForbidden();
});

test('a restored session changes its identifier', function (): void {
    $credential = rememberedDevice();
    Session::start();
    $before = Session::getId();

    $this->withCookie(config('session.cookie'), $before)
        ->withCookie(RememberedLoginCookie::NAME, $credential->toCookie())
        ->get('/faq');

    expect(Session::getId())->not->toBe($before);
});

test('an api call is served to the player of the remembered device', function (): void {
    $credential = rememberedDevice();

    $this->withCredentials()
        ->withCookie(RememberedLoginCookie::NAME, $credential->toCookie())
        ->getJson('/api/character-tasks')
        ->assertOk();
});

test('the page of a restored player counts as a visit of the day', function (): void {
    $credential = rememberedDevice();

    $this->withCookie(RememberedLoginCookie::NAME, $credential->toCookie())->get('/faq');

    $this->assertDatabaseHas('player_visit_days', ['bnet_user_id' => '42', 'visited_on' => '2026-12-27']);
});

test('an identified session is left alone, whatever the cookie says', function (): void {
    $credential = rememberedDevice('43');

    $this->withSession(adminSession('42'))
        ->withCookie(RememberedLoginCookie::NAME, $credential->toCookie())
        ->get('/faq')
        ->assertCookieMissing(RememberedLoginCookie::NAME)
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->where('auth.isAdmin', true)
            ->where('auth.rememberedDevice', false));

    expect(RememberedLogin::query()->sole()->last_used_at)->toBeNull();
});

test('a cookie that identifies nobody is forgotten in silence', function (callable $cookie): void {
    $credential = rememberedDevice();

    $value = $cookie($credential);
    $this->withCookie(RememberedLoginCookie::NAME, $value)
        ->get('/faq')
        ->assertOk()
        ->assertCookieExpired(RememberedLoginCookie::NAME)
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->where('auth.isAuthenticated', false)
            ->where('auth.rememberedDevice', false)
            ->where('flash.success', null)
            ->where('flash.error', null));
})->with([
    'unknown selector' => [fn (): string => RememberedCredential::generate()->toCookie()],
    'not a credential' => [fn (): string => 'anything'],
    'wrong validator' => [fn (RememberedCredential $credential): string => $credential->selector.':'.str_repeat('0', 64)],
    'expired' => [function (RememberedCredential $credential): string {
        RememberedLogin::query()->update(['expires_at' => '2026-12-27 10:00:00']);

        return $credential->toCookie();
    }],
]);

test('a cookie that was not written by the site is forgotten', function (): void {
    $this->withUnencryptedCookie(RememberedLoginCookie::NAME, RememberedCredential::generate()->toCookie())
        ->get('/faq')
        ->assertOk()
        ->assertCookieExpired(RememberedLoginCookie::NAME);
});

test('a replayed cookie removes the remembered login', function (): void {
    $credential = rememberedDevice();

    $this->withCookie(RememberedLoginCookie::NAME, $credential->selector.':'.str_repeat('0', 64))->get('/faq');

    expect(RememberedLogin::query()->count())->toBe(0);
});

test('an api call forgets a cookie that identifies nobody', function (): void {
    $this->withCredentials()
        ->withCookie(RememberedLoginCookie::NAME, RememberedCredential::generate()->toCookie())
        ->getJson('/api/character-tasks')
        ->assertUnauthorized()
        ->assertCookieExpired(RememberedLoginCookie::NAME);
});

test('a visitor without the cookie receives none', function (): void {
    $this->get('/faq')->assertOk()->assertCookieMissing(RememberedLoginCookie::NAME);
});
