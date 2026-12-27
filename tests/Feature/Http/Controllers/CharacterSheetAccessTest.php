<?php

declare(strict_types=1);

use App\Application\DTOs\CharacterProfileDTO;
use App\Application\Player\AccountRoster;
use App\Application\Player\RosterCharacter;
use App\Application\Services\CharacterProfileService;
use App\Application\Services\CrossCharacterService;
use App\Application\Services\PvpProfileService;
use App\Infrastructure\Blizzard\BlizzardApiClient;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\Expectation;

const SHEET_ENDPOINTS = [
    'profile' => '/api/character/hyjal/thrall',
    'talents' => '/api/character/hyjal/thrall/talents',
    'pvp' => '/api/character/hyjal/thrall/pvp',
];

function sheetProfile(string $name = 'Thrall', string $realm = 'Hyjal'): CharacterProfileDTO
{
    return new CharacterProfileDTO(
        name: $name,
        realm: $realm,
        race: 'Orc',
        class: 'Chaman',
        classId: 7,
        level: 80,
        ilvl: 620,
        faction: 'Horde',
        avatarUrl: 'https://example.com/avatar.jpg',
        classIconUrl: '',
        collections: [],
        mountsCount: 0,
        petsCount: 0,
    );
}

/**
 * Every door to Blizzard a sheet knows is closed: a call through any of them fails the test.
 */
function closeBlizzard(): void
{
    test()->mock(CharacterProfileService::class)->shouldNotReceive('getProfile');
    test()->mock(PvpProfileService::class)->shouldNotReceive('getForCharacter');
    $client = test()->mock(BlizzardApiClient::class);

    foreach (['get', 'getAsync', 'getResponse', 'getWithUserToken', 'getAccessToken'] as $method) {
        $client->shouldNotReceive($method);
    }
}

function rosterEntry(string $name, string $realmSlug = 'hyjal', int $level = 80, string $faction = 'HORDE'): RosterCharacter
{
    return new RosterCharacter(1, $name, ucfirst($realmSlug), $realmSlug, $level, 7, 2, $faction);
}

/**
 * @return array{bnet_user_id: string}
 */
function sessionOwning(RosterCharacter ...$characters): array
{
    return playerSession(attributes: ['characters' => new AccountRoster(array_values($characters))]);
}

/**
 * @return array<string, string|null>
 */
function gateMeta(TestResponse $testResponse): array
{
    return $testResponse->viewData('page')['props']['meta'];
}

// ─── Page, visitor ──────────────────────────────────────────

test('a visitor is invited to log in instead of the sheet, in every section and language', function (string $url): void {
    closeBlizzard();

    $this->get($url)
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->component('CharacterGatePage')
            ->where('variant', 'anonymous')
            ->missing('character')
            ->missing('ownCharacters')
            ->url($url));
})->with([
    'sheet' => '/character/hyjal/thrall',
    'section' => '/character/hyjal/thrall/endgame',
    'sub-tab' => '/character/hyjal/thrall/endgame/equipement',
    'english' => '/en/character/hyjal/thrall/endgame/equipement',
]);

test('the invitation says nothing of the character in its metadata, and stays out of the index', function (string $url, string $title): void {
    closeBlizzard();

    $testResponse = $this->get($url)->assertOk();
    $meta = gateMeta($testResponse);
    $canonicalUrl = $meta['canonicalUrl'];
    unset($meta['canonicalUrl'], $meta['ogUrl']);

    expect($meta['title'])->toBe($title)
        ->and($meta['robots'])->toBe('noindex')
        ->and($meta['jsonLd'])->toBeNull()
        ->and($meta['ogImage'])->toEndWith('/images/og-default.png')
        ->and(mb_strtolower(json_encode($meta, JSON_THROW_ON_ERROR)))->not->toContain('thrall')->not->toContain('hyjal')
        ->and($canonicalUrl)->toBe(url($url))
        ->and((string) $testResponse->getContent())->toContain('<meta name="robots" content="noindex">')->not->toContain('application/ld+json');
})->with([
    ['/character/hyjal/thrall', 'Fiche réservée à son propriétaire | WowPlanet'],
    ['/en/character/hyjal/thrall', 'Character sheet for its owner only | WowPlanet'],
]);

// ─── Page, owner ────────────────────────────────────────────

test('a player opens the sheet of every character of the account, across realms and factions', function (string $url, string $name): void {
    $this->mock(CrossCharacterService::class)->shouldIgnoreMissing();
    /** @var Expectation $profileExp */
    $profileExp = $this->mock(CharacterProfileService::class)->shouldReceive('getProfile');
    $profileExp->once()->andReturn(sheetProfile($name));

    $this->withSession(sessionOwning(rosterEntry('Thrall'), rosterEntry('Malfurion', 'kirin-tor', faction: 'ALLIANCE')))
        ->get($url)
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->component('CharacterPage')
            ->where('character.name', $name)
            ->where('isOwner', true));
})->with([
    ['/character/hyjal/thrall', 'Thrall'],
    ['/character/kirin-tor/malfurion', 'Malfurion'],
]);

test('opening a sheet leaves no trace of the character read', function (): void {
    $this->mock(CrossCharacterService::class)->shouldIgnoreMissing();
    /** @var Expectation $profileExp */
    $profileExp = $this->mock(CharacterProfileService::class)->shouldReceive('getProfile');
    $profileExp->andReturn(sheetProfile());

    $session = ownerSession();

    $writes = [];
    DB::listen(function (QueryExecuted $queryExecuted) use (&$writes): void {
        if (preg_match('/^(?:insert into|update|delete from) "(\w+)"/', $queryExecuted->sql, $matches) === 1) {
            $writes[] = $matches[1];
        }
    });

    $this->withSession($session)->get('/character/hyjal/thrall')->assertOk();

    // The day of the visit is the player's: neither table names a character opened.
    expect($writes)->toBe(['player_visit_days', 'players']);
});

test('ownership is decided on the stored characters, without reading the account on Blizzard', function (): void {
    $this->mock(CrossCharacterService::class)->shouldIgnoreMissing();
    $this->mock(BlizzardApiClient::class)->shouldNotReceive('getWithUserToken');
    /** @var Expectation $profileExp */
    $profileExp = $this->mock(CharacterProfileService::class)->shouldReceive('getProfile');
    $profileExp->andReturn(sheetProfile());

    $this->withSession(sessionOwning(rosterEntry('Thrall', 'Hyjal')))->get('/character/hyjal/thrall')->assertOk();
});

test('the owner keeps the sheet once the token has expired, and the page says so', function (): void {
    $this->mock(CrossCharacterService::class)->shouldIgnoreMissing();
    /** @var Expectation $profileExp */
    $profileExp = $this->mock(CharacterProfileService::class)->shouldReceive('getProfile');
    $profileExp->once()->andReturn(sheetProfile());
    $session = sessionOwning(rosterEntry('Thrall'));
    knownPlayer(attributes: ['blizzard_token_expires_at' => now()->subMinute()]);

    $this->withSession($session)
        ->get('/character/hyjal/thrall')
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->component('CharacterPage')
            ->where('auth.blizzardAccess', 'expired'));
});

// ─── Page, another player ───────────────────────────────────

test('another player is refused the sheet, and offered the highest three characters of the account', function (): void {
    closeBlizzard();
    $session = sessionOwning(
        rosterEntry('Baine', level: 12),
        rosterEntry('Zuljin', 'dalaran', 90),
        rosterEntry('Arthas', level: 90),
        rosterEntry('Jaina', level: 85),
        rosterEntry('Vol', level: 70),
    );

    $this->withSession($session)
        ->get('/character/kirin-tor/élune/endgame')
        ->assertForbidden()
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->component('CharacterGatePage')
            ->where('variant', 'refused')
            ->where('character', ['name' => 'Élune', 'realm' => 'Kirin Tor'])
            ->where('ownCharacters', [
                ['name' => 'Arthas', 'realm' => 'Hyjal', 'realmSlug' => 'hyjal', 'level' => 90, 'classId' => 7],
                ['name' => 'Zuljin', 'realm' => 'Dalaran', 'realmSlug' => 'dalaran', 'level' => 90, 'classId' => 7],
                ['name' => 'Jaina', 'realm' => 'Hyjal', 'realmSlug' => 'hyjal', 'level' => 85, 'classId' => 7],
            ]));
});

test('a player without any stored character is refused too, with no character to offer', function (): void {
    closeBlizzard();

    $this->withSession(playerSession())
        ->get('/character/hyjal/thrall')
        ->assertForbidden()
        ->assertInertia(fn (Assert $assert): Assert => $assert->where('variant', 'refused')->where('ownCharacters', []));
});

test('the refusal stays out of the index and shows no data of the character', function (string $url, string $title): void {
    closeBlizzard();

    $testResponse = $this->withSession(playerSession())->get($url)->assertForbidden();
    $meta = gateMeta($testResponse);

    expect($meta['title'])->toBe($title)
        ->and($meta['robots'])->toBe('noindex')
        ->and($meta['jsonLd'])->toBeNull()
        ->and($meta['ogImage'])->toEndWith('/images/og-default.png')
        ->and((string) $testResponse->getContent())->toContain('<meta name="robots" content="noindex">')->not->toContain('application/ld+json');
})->with([
    ['/character/hyjal/thrall', 'Ce personnage n’est pas sur votre compte | WowPlanet'],
    ['/en/character/hyjal/thrall', 'This character isn’t on your account | WowPlanet'],
]);

test('an address that names no possible sheet stays not found, logged in or not', function (string $url): void {
    closeBlizzard();

    $this->get($url)->assertNotFound()->assertInertia(fn (Assert $assert): Assert => $assert->component('CharacterPage'));
    $this->withSession(ownerSession())->get($url)->assertNotFound();
})->with(['/character/hyjal/abc123', '/character/hyjal/thrall/inventaire']);

// ─── JSON endpoints ─────────────────────────────────────────

test('a visitor is answered 401 by the endpoints of the sheet, without a Blizzard call', function (string $url): void {
    closeBlizzard();

    $this->withCredentials()->getJson($url)->assertUnauthorized()->assertExactJson(['error' => 'Not authenticated']);
})->with([...SHEET_ENDPOINTS, 'impossible name' => '/api/character/hyjal/abc123']);

test('another player is answered 403 by the endpoints of the sheet, without a Blizzard call', function (string $url): void {
    closeBlizzard();

    $this->withCredentials()
        ->withSession(sessionOwning(rosterEntry('Jaina'), rosterEntry('Thrall', 'dalaran')))
        ->getJson($url)
        ->assertForbidden()
        ->assertExactJson(['error' => 'Character not on this account']);
})->with(SHEET_ENDPOINTS);

test('the owner reaches the endpoints of the sheet, whatever the case of the url', function (string $url): void {
    $this->mock(CrossCharacterService::class)->shouldIgnoreMissing();
    /** @var Expectation $profileExp */
    $profileExp = $this->mock(CharacterProfileService::class)->shouldReceive('getProfile');
    $profileExp->andReturn(sheetProfile());
    /** @var Expectation $pvpExp */
    $pvpExp = $this->mock(PvpProfileService::class)->shouldReceive('getForCharacter');
    $pvpExp->andReturn(null);

    $this->withCredentials()->withSession(ownerSession())->getJson($url)->assertOk();
})->with([
    '/api/character/hyjal/thrall',
    '/api/character/Hyjal/THRALL',
    '/api/character/hyjal/thrall/pvp',
    '/api/character/Hyjal/THRALL/pvp',
]);

test('every route naming a character by realm and name is behind the ownership rule', function (): void {
    $unguarded = collect(resolve(Router::class)->getRoutes()->getRoutes())
        ->filter(fn (Route $route): bool => str_contains($route->uri(), 'character/{realm}/{name}'))
        ->reject(fn (Route $route): bool => in_array('character.owner', $route->gatherMiddleware(), true))
        ->map(fn (Route $route): string => $route->uri())
        ->sort()
        ->values()
        ->all();

    // The page decides for itself: it answers with an invitation or a refusal, not with an error.
    expect($unguarded)->toBe([
        'character/{realm}/{name}/{section?}/{sub?}',
        'en/character/{realm}/{name}/{section?}/{sub?}',
    ]);
});
