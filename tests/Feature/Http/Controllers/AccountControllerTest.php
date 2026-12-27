<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia as Assert;

dataset('hub views', [
    'characters' => ['/mon-compte', 'personnages'],
    'score' => ['/mon-compte/score', 'score'],
    'classes' => ['/mon-compte/classes', 'classes'],
    'todo' => ['/mon-compte/a-faire', 'a-faire'],
    'week' => ['/mon-compte/semaine', 'semaine'],
    'talebound' => ['/mon-compte/talebound', 'talebound'],
    'data' => ['/mon-compte/donnees', 'donnees'],
    'data in English' => ['/en/my-account/donnees', 'donnees'],
    'talebound in English' => ['/en/my-account/talebound', 'talebound'],
]);

test('renders the account hub on the requested view when authenticated', function (string $url, string $view): void {
    $this->withSession(playerSession())
        ->get($url)
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert->component('AccountPage')->where('view', $view));
})->with('hub views');

test('invites an anonymous visitor to sign in on the page they asked for', function (string $url): void {
    $this->get($url)
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert->component('AccountSignInPage'));
})->with('hub views');

test('remembers the requested view before asking to sign in', function (string $url): void {
    $this->get($url.'?tri=niveau')
        ->assertSessionHas('url.intended', $url.'?tri=niveau');
})->with('hub views');

test('renders the not found page for an unknown view', function (): void {
    $this->withSession(playerSession())
        ->get('/mon-compte/inventaire')
        ->assertNotFound()
        ->assertInertia(fn (Assert $assert): Assert => $assert->component('NotFoundPage'));
});

test('redirects the former account pages permanently to their view', function (string $from, string $to): void {
    $this->get($from)->assertStatus(301)->assertRedirect($to);
})->with([
    ['/my-characters', '/mon-compte'],
    ['/my-score', '/mon-compte/score'],
    ['/class-stats', '/mon-compte/classes'],
]);
