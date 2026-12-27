<?php

declare(strict_types=1);

use App\Models\Player;
use Inertia\Testing\AssertableInertia as Assert;

test('a visitor gets an anonymous auth state', function (): void {
    $this->get('/faq')->assertInertia(fn (Assert $assert): Assert => $assert
        ->where('auth.isAuthenticated', false)
        ->where('auth.isAdmin', false)
        ->where('auth.battletag', ''));
});

test('a signed-in player gets its auth state from the known player', function (): void {
    $this->withSession(adminSession())
        ->get('/faq')
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->where('auth.isAuthenticated', true)
            ->where('auth.isAdmin', true)
            ->where('auth.battletag', Player::query()->findOrFail('12345')->battletag));
});

test('a known player without a battletag is shared with an empty one', function (): void {
    $this->withSession(playerSession('42', ['battletag' => null]))
        ->get('/faq')
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->where('auth.isAuthenticated', true)
            ->where('auth.isAdmin', false)
            ->where('auth.battletag', ''));
});

test('a session naming a player that no longer exists is shared as anonymous', function (): void {
    $this->withSession(['bnet_user_id' => '404', 'is_admin' => true, 'blizzard_user_token' => 'token', 'bnet_battletag' => 'Thrall#1234'])
        ->get('/faq')
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->where('auth.isAuthenticated', false)
            ->where('auth.isAdmin', false)
            ->where('auth.battletag', ''));
});

test('no token of the player reaches the page', function (): void {
    $content = (string) $this->withSession(playerSession('42', ['blizzard_token' => 'user-token-secret']))
        ->get('/faq')
        ->getContent();

    expect($content)->not->toContain('user-token-secret');
});

test('a visitor has no blizzard access and no account data', function (): void {
    $this->get('/faq')->assertInertia(fn (Assert $assert): Assert => $assert
        ->where('auth.blizzardAccess', null)
        ->where('auth.accountDataAt', null));
});

test('a player whose token is still valid is shared with a valid access', function (): void {
    $this->withSession(playerSession('42', ['blizzard_token_expires_at' => now()->addHour()]))
        ->get('/mon-compte')
        ->assertInertia(fn (Assert $assert): Assert => $assert->where('auth.blizzardAccess', 'valid'));
});

test('an expired token keeps the account served, with the date of its data', function (): void {
    $this->travelTo('2026-12-27 10:00:00');

    $this->withSession(playerSession('42', [
        'blizzard_token_expires_at' => '2026-12-17 20:00:00',
        'characters_synced_at' => '2026-12-16 20:00:00',
    ]))
        ->get('/mon-compte/score')
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->component('AccountPage')
            ->where('auth.isAuthenticated', true)
            ->where('auth.blizzardAccess', 'expired')
            ->where('auth.accountDataAt', '2026-12-16T20:00:00+00:00'));
});

test('account data that was never read is shared without a date', function (): void {
    $this->withSession(playerSession('42', ['blizzard_token' => null, 'blizzard_token_expires_at' => null, 'characters_synced_at' => null]))
        ->get('/mon-compte')
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->component('AccountPage')
            ->where('auth.blizzardAccess', 'expired')
            ->where('auth.accountDataAt', null));
});
