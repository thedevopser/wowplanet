<?php

declare(strict_types=1);

use App\Application\Services\CharacterSeoService;
use App\Domain\ValueObjects\ScoreWeights;
use App\Models\WowAchievement;
use App\Models\WowMount;
use App\Models\WowQuest;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\Expectation;

test('home renders HomePage via inertia with meta', function (): void {
    $mock = $this->mock(CharacterSeoService::class);
    /** @var Expectation $exp */
    $exp = $mock->shouldReceive('getHomeMeta');
    $exp->once()->andReturn([
        'title' => 'WowPlanet',
        'description' => 'Test description',
        'ogTitle' => 'WowPlanet',
        'ogDescription' => 'Test',
        'ogImage' => 'https://example.com/image.png',
        'ogUrl' => 'https://example.com',
        'ogType' => 'website',
        'canonicalUrl' => 'https://example.com',
        'jsonLd' => '{}',
    ]);

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->component('HomePage')
            ->where('meta.title', 'WowPlanet')
            ->where('auth.isAuthenticated', false)
            ->where('auth.isAdmin', false)
        );
});

test('unknown url renders NotFoundPage with 404 status', function (): void {
    $this->get('/une-page-qui-nexiste-pas')
        ->assertStatus(404)
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->component('NotFoundPage')
        );
});

test('sitemap returns xml', function (): void {
    $mock = $this->mock(CharacterSeoService::class);
    /** @var Expectation $exp */
    $exp = $mock->shouldReceive('generateSitemapIndex');
    $exp->once()->andReturn('<?xml version="1.0" encoding="UTF-8"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"></sitemapindex>');

    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
});

test('robots returns plain text', function (): void {
    $testResponse = $this->get('/robots.txt');

    $testResponse->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8');

    $content = $testResponse->getContent();
    expect($content)->toBeString()
        ->toContain('User-agent: *')
        ->toContain('Disallow: /api/')
        ->not->toContain('/character/')
        ->not->toContain('/mon-compte')
        ->toContain('Sitemap:');
});

test('faq page renders FaqPage via inertia with unique meta and json-ld', function (): void {
    $this->get('/faq')
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->component('FaqPage')
            ->where('meta.title', 'FAQ - Questions fréquentes | WowPlanet')
            ->where('meta.canonicalUrl', rtrim((string) config('app.url'), '/').'/faq')
            ->has('meta.jsonLd')
        );
});

test('the faq announces the same counts as the database index', function (): void {
    WowMount::factory()->count(3)->create(['is_active' => true]);
    WowMount::factory()->create(['is_active' => false]);
    WowAchievement::factory()->count(2)->create(['is_active' => true]);
    WowQuest::factory()->count(4)->create(['is_active' => true]);

    $databaseCounts = $this->get('/base-de-donnees')->inertiaProps('counts');

    $this->get('/faq')->assertInertia(fn (Assert $assert): Assert => $assert
        ->where('counts', $databaseCounts)
        ->where('counts.mounts', 3)
        ->where('counts.achievements', 2)
        ->where('counts.quests', 4)
    );
});

test('the faq lists the dimensions of the score as the score weighs them', function (): void {
    $this->get('/faq')->assertInertia(fn (Assert $assert): Assert => $assert
        ->where('scoreDimensions', array_keys(ScoreWeights::WEIGHTS))
    );
});

test('cgu page renders CguPage via inertia with unique meta', function (): void {
    $this->get('/cgu')
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->component('CguPage')
            ->where('meta.title', "Conditions générales d'utilisation | WowPlanet")
            ->where('meta.jsonLd', null)
        );
});

test('privacy page renders PrivacyPage via inertia with unique meta', function (): void {
    $this->get('/privacy')
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->component('PrivacyPage')
            ->where('meta.title', 'Politique de confidentialité | WowPlanet')
            ->where('meta.jsonLd', null)
        );
});

test('addons page renders AddonsPage via inertia with unique meta and json-ld', function (): void {
    $this->get('/addons')
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->component('AddonsPage')
            ->where('meta.title', 'Addons WoW : MapTidy, WhatTodo, TankTruckReverse | WowPlanet')
            ->where('meta.canonicalUrl', rtrim((string) config('app.url'), '/').'/addons')
            ->has('meta.jsonLd')
        );
});

test('faq json-ld promises neither a character search nor public sheets', function (): void {
    /** @var array{props: array{meta: array{jsonLd: string}}} $page */
    $page = $this->get('/faq')->viewData('page');

    expect($page['props']['meta']['jsonLd'])
        ->not->toContain('recherche de personnages')
        ->not->toContain('fiches publiques')
        ->toContain('visible de leur seul propriétaire');
});

test('faq json-ld announces the three task resets at 4am UTC, with the hour in Paris', function (): void {
    /** @var array{props: array{meta: array{jsonLd: string}}} $page */
    $page = $this->get('/faq')->viewData('page');

    expect($page['props']['meta']['jsonLd'])
        ->toContain('quotidiennes se réinitialisent chaque jour à 4 h UTC')
        ->toContain('hebdomadaires chaque mercredi à 4 h UTC')
        ->toContain('mensuelles le 1er de chaque mois à 4 h UTC')
        ->toContain('5 h à Paris en hiver, 6 h en été')
        ->not->toContain('à 5h');
});

test('home serves the real catalogue counts instead of written figures', function (): void {
    WowMount::factory()->count(3)->create(['is_active' => true]);
    WowMount::factory()->create(['is_active' => false]);

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->component('HomePage')
            ->where('counts.mounts', 3)
            ->has('counts.appearances')
            ->has('counts.recipes')
        );
});
