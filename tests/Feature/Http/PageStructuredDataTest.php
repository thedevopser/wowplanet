<?php

declare(strict_types=1);

use App\Application\DTOs\CharacterProfileDTO;
use App\Application\Services\CharacterProfileService;
use App\Application\Services\PvpLeaderboardService;
use App\Application\Services\UserCharacterService;
use Illuminate\Testing\TestResponse;
use Mockery\Expectation;

function structuredDataSiteUrl(): string
{
    return rtrim((string) config('app.url'), '/');
}

/**
 * @return array{meta: array{title: string, canonicalUrl: string}, jsonLd: array<string, mixed>}
 */
function structuredDataOf(TestResponse $response): array
{
    /** @var array{props: array{meta: array{title: string, canonicalUrl: string, jsonLd: string}}} $page */
    $page = $response->assertOk()->viewData('page');
    $meta = $page['props']['meta'];

    /** @var array<string, mixed> $jsonLd */
    $jsonLd = json_decode($meta['jsonLd'], true, flags: JSON_THROW_ON_ERROR);

    return ['meta' => $meta, 'jsonLd' => $jsonLd];
}

function stubStructuredDataLeaderboard(): void
{
    $leaderboard = test()->mock(PvpLeaderboardService::class);
    /** @var Expectation $bracketsExp */
    $bracketsExp = $leaderboard->shouldReceive('availableBrackets');
    $bracketsExp->andReturn([]);
    /** @var Expectation $boardExp */
    $boardExp = $leaderboard->shouldReceive('leaderboard');
    $boardExp->andReturn([
        'bracket' => '3v3',
        'label' => 'Arène 3c3',
        'seasonId' => 40,
        'entries' => [],
        'total' => 0,
        'currentPage' => 1,
        'lastPage' => 1,
        'unavailable' => false,
    ]);
}

function stubStructuredDataCharacter(): void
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
        mountsCount: 0,
        petsCount: 0,
    ));
}

test('home links organization, website and web application in one graph', function (string $url, string $language): void {
    $jsonLd = structuredDataOf($this->get($url))['jsonLd'];
    $organizationId = structuredDataSiteUrl().'/#organization';

    expect($jsonLd['@context'])->toBe('https://schema.org')
        ->and(array_column($jsonLd['@graph'], '@type'))->toBe(['Organization', 'WebSite', 'WebApplication'])
        ->and(array_column($jsonLd['@graph'], '@id'))->toBe([
            $organizationId,
            structuredDataSiteUrl().'/#website',
            structuredDataSiteUrl().'/#webapp',
        ])
        ->and($jsonLd['@graph'][1]['publisher'])->toBe(['@id' => $organizationId])
        ->and($jsonLd['@graph'][2]['publisher'])->toBe(['@id' => $organizationId])
        ->and($jsonLd['@graph'][1]['inLanguage'])->toBe($language)
        ->and($jsonLd['@graph'][2]['inLanguage'])->toBe($language);
})->with([
    'french' => ['/', 'fr'],
    'english' => ['/en', 'en'],
]);

test('home publishes no unconfirmed organization property', function (): void {
    $organization = structuredDataOf($this->get('/'))['jsonLd']['@graph'][0];

    expect($organization)->not->toHaveKeys(['logo', 'sameAs'])
        ->and($this->get('/')->viewData('page')['props']['meta']['jsonLd'])->not->toContain('SearchAction');
});

test('a static page exposes a web page named after its title, with its breadcrumb', function (string $url, string $crumb): void {
    stubStructuredDataLeaderboard();

    ['meta' => $meta, 'jsonLd' => $jsonLd] = structuredDataOf($this->get($url));
    $homeUrl = str_starts_with($url, '/en/') ? structuredDataSiteUrl().'/en' : structuredDataSiteUrl();

    expect($jsonLd['@type'])->toBe('WebPage')
        ->and($jsonLd['@id'])->toBe($meta['canonicalUrl'].'#webpage')
        ->and($jsonLd['name'])->toBe($meta['title'])
        ->and($jsonLd['url'])->toBe($meta['canonicalUrl'])
        ->and($jsonLd['isPartOf'])->toBe(['@id' => structuredDataSiteUrl().'/#website'])
        ->and($jsonLd['breadcrumb']['@type'])->toBe('BreadcrumbList')
        ->and($jsonLd['breadcrumb']['itemListElement'])->toBe([
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'WowPlanet', 'item' => $homeUrl],
            ['@type' => 'ListItem', 'position' => 2, 'name' => $crumb, 'item' => $meta['canonicalUrl']],
        ]);
})->with([
    'addons' => ['/addons', 'Addons'],
    'english addons' => ['/en/addons', 'Addons'],
    'pvp leaderboards' => ['/classements-pvp', 'Classements PvP'],
    'english pvp leaderboards' => ['/en/pvp-leaderboards', 'PvP leaderboards'],
]);

test('a character profile page carries its breadcrumb', function (): void {
    stubStructuredDataCharacter();

    ['meta' => $meta, 'jsonLd' => $jsonLd] = structuredDataOf($this->get('/character/hyjal/thrall'));

    expect($jsonLd['@type'])->toBe('ProfilePage')
        ->and($jsonLd['mainEntity']['@type'])->toBe('Person')
        ->and($jsonLd['mainEntity']['name'])->toBe('Thrall')
        ->and($jsonLd['isPartOf'])->toBe(['@id' => structuredDataSiteUrl().'/#website'])
        ->and($jsonLd['breadcrumb']['itemListElement'])->toBe([
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'WowPlanet', 'item' => structuredDataSiteUrl()],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Thrall', 'item' => $meta['canonicalUrl']],
        ]);
});
