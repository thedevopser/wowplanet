<?php

declare(strict_types=1);

use App\Application\DTOs\CharacterProfileDTO;
use App\Application\Services\CharacterProfileService;
use App\Application\Services\UserCharacterService;
use App\Models\WowMount;
use Mockery\Expectation;

const INDEXABLE_ROBOTS_META = '<meta name="robots" content="max-image-preview:large">';

const NOINDEX_ROBOTS_META = '<meta name="robots" content="noindex">';

function stubAnonymousVisitorWithProfile(): void
{
    $auth = test()->mock(UserCharacterService::class);
    /** @var Expectation $authExp */
    $authExp = $auth->shouldReceive('isAuthenticated');
    $authExp->andReturnFalse();

    $profiles = test()->mock(CharacterProfileService::class);
    /** @var Expectation $profileExp */
    $profileExp = $profiles->shouldReceive('getProfile');
    $profileExp->andReturn(new CharacterProfileDTO(
        name: 'Thrall',
        realm: 'Hyjal',
        race: 'Orc',
        class: 'Chaman',
        classId: 7,
        level: 80,
        ilvl: 620,
        faction: 'Horde',
        avatarUrl: 'https://example.com/avatar.jpg',
        classIconUrl: 'https://example.com/class-icon.jpg',
        collections: [],
        mountsCount: 150,
        petsCount: 80,
    ));
}

test('a character sheet is kept out of the index in both languages', function (string $url): void {
    stubAnonymousVisitorWithProfile();

    $content = (string) $this->get($url)->assertOk()->getContent();

    expect($content)->toContain(NOINDEX_ROBOTS_META)
        ->not->toContain(INDEXABLE_ROBOTS_META)
        ->toContain('"@type":"ProfilePage"');
})->with(['/character/hyjal/thrall', '/en/character/hyjal/thrall']);

test('a character that cannot be found is kept out of the index in both languages', function (string $url): void {
    $content = (string) $this->get($url)->assertNotFound()->getContent();

    expect($content)->toContain(NOINDEX_ROBOTS_META);
})->with(['/character/hyjal/x', '/en/character/hyjal/x']);

test('the account hub is kept out of the index in both languages', function (string $url): void {
    $content = (string) $this->withSession(['blizzard_user_token' => 'fake-token'])
        ->get($url)
        ->assertOk()
        ->getContent();

    expect($content)->toContain(NOINDEX_ROBOTS_META)
        ->not->toContain(INDEXABLE_ROBOTS_META);
})->with(['/mon-compte', '/mon-compte/score', '/en/my-account', '/en/my-account/talebound']);

test('the account hub asks not to be indexed when it sends an anonymous visitor home', function (string $url): void {
    $this->get($url)
        ->assertRedirect('/')
        ->assertHeader('X-Robots-Tag', 'noindex');
})->with(['/mon-compte', '/en/my-account']);

test('a public page keeps its indexable robots meta', function (string $url): void {
    WowMount::factory()->count(5)->create(['category' => 'Volantes', 'is_active' => true]);

    $content = (string) $this->get($url)->assertOk()->getContent();

    expect($content)->toContain(INDEXABLE_ROBOTS_META)
        ->not->toContain('noindex');
})->with(['/', '/en', '/faq', '/base-de-donnees', '/base-de-donnees/montures', '/base-de-donnees/montures/volantes', '/en/database/mounts/volantes']);
