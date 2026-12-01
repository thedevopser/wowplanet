<?php

declare(strict_types=1);

use App\Application\DTOs\CharacterProfileDTO;
use App\Application\Services\CharacterProfileService;
use App\Application\Services\CrossCharacterService;
use App\Application\Services\UserCharacterService;
use App\Domain\Exceptions\BlizzardUnavailableException;
use App\Domain\Exceptions\CharacterNotFoundException;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\Expectation;

function characterPageDTO(): CharacterProfileDTO
{
    return new CharacterProfileDTO(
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
    );
}

test('show returns character profile', function (): void {
    $characterProfileDTO = new CharacterProfileDTO(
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
    );

    $mock = $this->mock(CharacterProfileService::class);
    /** @var Expectation $exp */
    $exp = $mock->shouldReceive('getProfile');
    $exp->once()->with('hyjal', 'thrall')->andReturn($characterProfileDTO);

    $this->getJson('/api/character/hyjal/thrall')
        ->assertOk()
        ->assertJsonFragment([
            'name' => 'Thrall',
            'realm' => 'Hyjal',
            'level' => 80,
            'classId' => 7,
            'decorCount' => 0,
        ]);
});

test('show returns 404 when character not found', function (): void {
    $mock = $this->mock(CharacterProfileService::class);
    /** @var Expectation $exp */
    $exp = $mock->shouldReceive('getProfile');
    $exp->once()->with('hyjal', 'unknown')->andThrow(new Exception('Character not found'));

    $this->getJson('/api/character/hyjal/unknown')
        ->assertNotFound()
        ->assertJsonStructure(['error']);
});

test('page redirects to lowercase url', function (): void {
    $this->get('/character/HYJAL/THRALL')
        ->assertRedirect('/character/hyjal/thrall')
        ->assertStatus(301);
});

test('page renders Inertia component with character and meta', function (): void {
    $auth = $this->mock(UserCharacterService::class);
    /** @var Expectation $authExp */
    $authExp = $auth->shouldReceive('isAuthenticated');
    $authExp->andReturnFalse();

    $profiles = $this->mock(CharacterProfileService::class);
    /** @var Expectation $profileExp */
    $profileExp = $profiles->shouldReceive('getProfile');
    $profileExp->once()->with('hyjal', 'thrall')->andReturn(characterPageDTO());

    $this->get('/character/hyjal/thrall')
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->component('CharacterPage')
            ->where('character.name', 'Thrall')
            ->where('realm', 'hyjal')
            ->where('name', 'thrall')
            ->where('meta.ogType', 'profile')
            ->has('meta.jsonLd')
        );
});

test('page returns 404 when profile cannot be fetched', function (): void {
    $auth = $this->mock(UserCharacterService::class);
    /** @var Expectation $authExp */
    $authExp = $auth->shouldReceive('isAuthenticated');
    $authExp->andReturnFalse();

    $profiles = $this->mock(CharacterProfileService::class);
    /** @var Expectation $profileExp */
    $profileExp = $profiles->shouldReceive('getProfile');
    $profileExp->once()->andThrow(new Exception('Blizzard API error'));

    $this->get('/character/hyjal/unknown')
        ->assertStatus(404)
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->component('CharacterPage')
            ->where('character', null)
            ->where('meta.jsonLd', null)
        );
});

test('page tells whether the character belongs to the signed-in user', function (bool $owned): void {
    $auth = $this->mock(UserCharacterService::class);
    /** @var Expectation $authExp */
    $authExp = $auth->shouldReceive('isAuthenticated');
    $authExp->andReturnTrue();

    $cross = $this->mock(CrossCharacterService::class);
    $cross->shouldIgnoreMissing();
    /** @var Expectation $ownsExp */
    $ownsExp = $auth->shouldReceive('ownsCharacter');
    $ownsExp->once()->with('hyjal', 'thrall')->andReturn($owned);

    $profiles = $this->mock(CharacterProfileService::class);
    /** @var Expectation $profileExp */
    $profileExp = $profiles->shouldReceive('getProfile');
    $profileExp->andReturn(characterPageDTO());

    $this->get('/character/hyjal/thrall')
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert->where('isOwner', $owned));
})->with([true, false]);

test('page never marks a character as owned for a visitor', function (): void {
    $auth = $this->mock(UserCharacterService::class);
    /** @var Expectation $authExp */
    $authExp = $auth->shouldReceive('isAuthenticated');
    $authExp->andReturnFalse();

    $auth->shouldNotReceive('ownsCharacter');

    $profiles = $this->mock(CharacterProfileService::class);
    /** @var Expectation $profileExp */
    $profileExp = $profiles->shouldReceive('getProfile');
    $profileExp->andReturn(characterPageDTO());

    $this->get('/character/hyjal/thrall')
        ->assertInertia(fn (Assert $assert): Assert => $assert->where('isOwner', false));
});

test('page merges only an owned character into the account cross-character data', function (bool $owned): void {
    $auth = $this->mock(UserCharacterService::class);
    /** @var Expectation $authExp */
    $authExp = $auth->shouldReceive('isAuthenticated');
    $authExp->andReturnTrue();
    /** @var Expectation $ownsExp */
    $ownsExp = $auth->shouldReceive('ownsCharacter');
    $ownsExp->andReturn($owned);

    $profiles = $this->mock(CharacterProfileService::class);
    /** @var Expectation $profileExp */
    $profileExp = $profiles->shouldReceive('getProfile');
    $profileExp->andReturn(characterPageDTO());

    $cross = $this->mock(CrossCharacterService::class);
    /** @var Expectation $mergeExp */
    $mergeExp = $cross->shouldReceive('mergeCurrentCharacter');
    $mergeExp->times($owned ? 1 : 0);

    $this->get('/character/hyjal/thrall')->assertOk();
})->with(['owned character' => true, 'another player character' => false]);

test('show merges only an owned character into the account cross-character data', function (bool $owned): void {
    $auth = $this->mock(UserCharacterService::class);
    /** @var Expectation $authExp */
    $authExp = $auth->shouldReceive('isAuthenticated');
    $authExp->andReturnTrue();
    /** @var Expectation $ownsExp */
    $ownsExp = $auth->shouldReceive('ownsCharacter');
    $ownsExp->with('hyjal', 'thrall')->andReturn($owned);

    $profiles = $this->mock(CharacterProfileService::class);
    /** @var Expectation $profileExp */
    $profileExp = $profiles->shouldReceive('getProfile');
    $profileExp->andReturn(characterPageDTO());

    $cross = $this->mock(CrossCharacterService::class);
    /** @var Expectation $mergeExp */
    $mergeExp = $cross->shouldReceive('mergeCurrentCharacter');
    $mergeExp->times($owned ? 1 : 0);

    $this->getJson('/api/character/hyjal/thrall')->assertOk();
})->with(['owned character' => true, 'another player character' => false]);

function stubVisitorSheet(): void
{
    $auth = test()->mock(UserCharacterService::class);
    /** @var Expectation $authExp */
    $authExp = $auth->shouldReceive('isAuthenticated');
    $authExp->andReturnFalse();

    $profiles = test()->mock(CharacterProfileService::class);
    /** @var Expectation $profileExp */
    $profileExp = $profiles->shouldReceive('getProfile');
    $profileExp->andReturn(characterPageDTO());
}

test('page opens the overview without segment', function (): void {
    stubVisitorSheet();

    $this->get('/character/hyjal/thrall')
        ->assertInertia(fn (Assert $assert): Assert => $assert->where('section', null)->where('sub', null));
});

test('page opens the requested section and sub-tab', function (string $url, string $section, string $sub): void {
    stubVisitorSheet();

    $this->get($url)
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->component('CharacterPage')
            ->where('section', $section)
            ->where('sub', $sub));
})->with([
    ['/character/hyjal/thrall/collections/montures', 'collections', 'montures'],
    ['/character/hyjal/thrall/endgame', 'endgame', 'mythique-plus'],
    ['/character/hyjal/thrall/progression/metiers', 'progression', 'metiers'],
]);

test('a sub-route keeps the sheet as its canonical page', function (): void {
    stubVisitorSheet();

    $this->get('/character/hyjal/thrall/collections/montures')
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->where('meta.canonicalUrl', rtrim((string) config('app.url'), '/').'/character/hyjal/thrall'));
});

test('an unknown segment renders the not found sheet', function (string $url): void {
    stubVisitorSheet();

    $this->get($url)
        ->assertNotFound()
        ->assertInertia(fn (Assert $assert): Assert => $assert->component('CharacterPage')->where('character', null));
})->with(['/character/hyjal/thrall/inventaire', '/character/hyjal/thrall/progression/montures']);

test('an uppercase segment is redirected to its lowercase form', function (): void {
    $this->get('/character/hyjal/thrall/Collections/Montures')
        ->assertStatus(301)
        ->assertRedirect('/character/hyjal/thrall/collections/montures');
});

test('page renders the not found sheet without asking Blizzard for a name that cannot exist', function (string $url): void {
    $this->mock(CharacterProfileService::class)->shouldNotReceive('getProfile');

    $this->get($url)
        ->assertNotFound()
        ->assertInertia(fn (Assert $assert): Assert => $assert->component('CharacterPage')->where('character', null));
})->with([
    'one letter' => '/character/stormscale/d',
    'thirteen letters' => '/character/hyjal/abcdefghijklm',
    'digits' => '/character/hyjal/abc123',
    'space' => '/character/hyjal/thr%20all',
    'punctuation' => '/character/hyjal/thrall.',
    'realm with underscore' => '/character/tarren_mill/thrall',
    'realm with space' => '/character/tarren%20mill/thrall',
]);

test('page asks Blizzard for an accented name', function (string $name): void {
    stubVisitorSheet();

    $this->get('/character/ravencrest/'.rawurlencode($name))->assertOk();
})->with(['varimâ', 'fîññ', 'jåime']);

test('show returns 404 without asking Blizzard for a name that cannot exist', function (string $url): void {
    $this->mock(CharacterProfileService::class)->shouldNotReceive('getProfile');

    $this->getJson($url)
        ->assertNotFound()
        ->assertJsonStructure(['error']);
})->with([
    'one letter' => '/api/character/stormscale/d',
    'digits' => '/api/character/hyjal/abc123',
    'realm with underscore' => '/api/character/tarren_mill/thrall',
]);

function profileFails(Throwable $throwable): void
{
    $auth = test()->mock(UserCharacterService::class);
    /** @var Expectation $authExp */
    $authExp = $auth->shouldReceive('isAuthenticated');
    $authExp->andReturnFalse();

    $profiles = test()->mock(CharacterProfileService::class);
    /** @var Expectation $profileExp */
    $profileExp = $profiles->shouldReceive('getProfile');
    $profileExp->andThrow($throwable);
}

test('a character Blizzard does not know is logged as information, not as an error', function (string $url): void {
    profileFails(CharacterNotFoundException::on('ravencrest', 'varimâ'));
    Log::spy();

    $this->get($url)->assertNotFound();

    Log::shouldHaveReceived('info')->once()->withArgs(fn (string $message): bool => $message === 'Character not found on Blizzard');
    Log::shouldNotHaveReceived('error');
})->with(['page' => '/character/ravencrest/varim%C3%A2', 'json' => '/api/character/ravencrest/varim%C3%A2']);

test('any other failure of the profile is still logged as an error', function (string $url): void {
    profileFails(new RuntimeException('Connection timed out'));
    Log::spy();

    $this->get($url)->assertNotFound();

    Log::shouldHaveReceived('error')->once();
})->with(['page' => '/character/ravencrest/varim%C3%A2', 'json' => '/api/character/ravencrest/varim%C3%A2']);

test('page tells the visitor to come back when Blizzard is saturated', function (): void {
    profileFails(BlizzardUnavailableException::retryAfter(12));

    $this->get('/character/ravencrest/varim%C3%A2')
        ->assertStatus(503)
        ->assertHeader('Retry-After', '12')
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->component('CharacterPage')
            ->where('character', null)
            ->where('unavailable', true));
});

test('page renders a missing character as not unavailable', function (): void {
    profileFails(CharacterNotFoundException::on('ravencrest', 'varimâ'));

    $this->get('/character/ravencrest/varim%C3%A2')
        ->assertInertia(fn (Assert $assert): Assert => $assert->where('unavailable', false));
});

test('show answers 503 with the delay when Blizzard is saturated', function (): void {
    profileFails(BlizzardUnavailableException::retryAfter(12));

    $this->getJson('/api/character/ravencrest/varim%C3%A2')
        ->assertStatus(503)
        ->assertHeader('Retry-After', '12')
        ->assertJson(['error' => 'Blizzard API is temporarily unavailable']);
});

test('a saturated Blizzard is logged as a warning, not as an error', function (string $url): void {
    profileFails(BlizzardUnavailableException::retryAfter(12));
    Log::spy();

    $this->get($url)->assertStatus(503);

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message): bool => $message === 'Blizzard API saturated');
    Log::shouldNotHaveReceived('error');
})->with(['page' => '/character/ravencrest/varim%C3%A2', 'json' => '/api/character/ravencrest/varim%C3%A2']);

function signedInViewer(bool $owner): void
{
    $auth = test()->mock(UserCharacterService::class);
    /** @var Expectation $authExp */
    $authExp = $auth->shouldReceive('isAuthenticated');
    $authExp->andReturnTrue();
    /** @var Expectation $ownsExp */
    $ownsExp = $auth->shouldReceive('ownsCharacter');
    $ownsExp->andReturn($owner);

    test()->mock(CrossCharacterService::class)->shouldIgnoreMissing();
}

function expectSheetBuilds(int $times): void
{
    $profiles = test()->mock(CharacterProfileService::class);
    /** @var Expectation $profileExp */
    $profileExp = $profiles->shouldReceive('getProfile');
    $profileExp->times($times)->andReturn(characterPageDTO());
}

test('visitors share the sheet built for the first of them, page and JSON alike', function (): void {
    $auth = $this->mock(UserCharacterService::class);
    /** @var Expectation $authExp */
    $authExp = $auth->shouldReceive('isAuthenticated');
    $authExp->andReturnFalse();
    expectSheetBuilds(1);

    $this->get('/character/hyjal/thrall')->assertOk();
    $this->get('/character/hyjal/thrall')->assertOk();
    $this->getJson('/api/character/hyjal/thrall')->assertOk();
});

test('the owner always sees a sheet freshly built from Blizzard', function (string $url): void {
    signedInViewer(owner: true);
    expectSheetBuilds(2);

    $this->get($url)->assertOk();
    $this->get($url)->assertOk();
})->with(['page' => '/character/hyjal/thrall', 'json' => '/api/character/hyjal/thrall']);

test('a signed-in player looking at another sheet is served the cache', function (): void {
    signedInViewer(owner: false);
    expectSheetBuilds(1);

    $this->get('/character/hyjal/thrall')->assertOk();
    $this->get('/character/hyjal/thrall')->assertOk();
});

test('each log of the sheet names the visitor address seen behind the proxy', function (Throwable $failure, string $level, string $url): void {
    profileFails($failure);
    Log::spy();

    $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.2', 'HTTP_X_FORWARDED_FOR' => '203.0.113.7'])->get($url);

    Log::shouldHaveReceived($level)->once()->withArgs(fn (string $message, array $context): bool => ($context['ip'] ?? null) === '203.0.113.7');
})->with([
    'not found' => [CharacterNotFoundException::on('ravencrest', 'varimâ'), 'info'],
    'saturated' => [BlizzardUnavailableException::retryAfter(12), 'warning'],
    'other failure' => [new RuntimeException('Connection timed out'), 'error'],
])->with(['page' => '/character/ravencrest/varim%C3%A2', 'json' => '/api/character/ravencrest/varim%C3%A2']);

test('each log of the sheet names the visitor user agent', function (Throwable $failure, string $level, string $url): void {
    profileFails($failure);
    Log::spy();

    $this->withHeader('User-Agent', 'meta-externalagent/1.1')->get($url);

    Log::shouldHaveReceived($level)->once()->withArgs(fn (string $message, array $context): bool => ($context['user_agent'] ?? null) === 'meta-externalagent/1.1');
})->with([
    'not found' => [CharacterNotFoundException::on('ravencrest', 'varimâ'), 'info'],
    'saturated' => [BlizzardUnavailableException::retryAfter(12), 'warning'],
    'other failure' => [new RuntimeException('Connection timed out'), 'error'],
])->with(['page' => '/character/ravencrest/varim%C3%A2', 'json' => '/api/character/ravencrest/varim%C3%A2']);
