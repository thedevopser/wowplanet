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
