<?php

declare(strict_types=1);

use App\Application\Player\AccountRoster;
use App\Application\Player\RosterCharacter;
use App\Application\Services\UserCharacterService;
use App\Infrastructure\Blizzard\BlizzardApiClient;
use App\Infrastructure\Blizzard\Responses\ResponsePayload;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Session;

beforeEach(function (): void {
    config(['services.blizzard.region' => 'eu']);
    Cache::flush();
});

function signInWithToken(): void
{
    Session::put(playerSession('42', ['blizzard_token' => 'user-token', 'blizzard_token_expires_at' => now()->addDay()]));
}

// ─── isAuthenticated ────────────────────────────────────────

test('a session naming a known player is authenticated', function (): void {
    Session::put(playerSession());

    expect(resolve(UserCharacterService::class)->isAuthenticated())->toBeTrue();
});

test('a session without a known player is not authenticated', function (array $session): void {
    Session::put($session);

    expect(resolve(UserCharacterService::class)->isAuthenticated())->toBeFalse();
})->with([
    'empty' => [[]],
    'former token alone' => [['blizzard_user_token' => 'some-token']],
    'unknown account' => [['bnet_user_id' => '404']],
]);

// ─── logout ─────────────────────────────────────────────────

test('logout forgets the identity of the session', function (): void {
    Session::put([...playerSession(), 'is_admin' => true]);

    resolve(UserCharacterService::class)->logout();

    expect(resolve(UserCharacterService::class)->isAuthenticated())->toBeFalse()
        ->and(Session::has('bnet_user_id'))->toBeFalse()
        ->and(Session::has('is_admin'))->toBeFalse();
});

// ─── getUserCharacters ──────────────────────────────────────

test('the characters of the account can be listed without their avatars, in a single call', function (): void {
    signInWithToken();

    $mock = $this->mock(BlizzardApiClient::class);
    $mock->shouldReceive('getWithUserToken')
        ->once()
        ->with('profile/user/wow', 'user-token')
        ->andReturn(ResponsePayload::forEndpoint('profile/user/wow', [
            'wow_accounts' => [['characters' => [['name' => 'Thrall', 'realm' => ['name' => 'Hyjal', 'slug' => 'hyjal'], 'level' => 80]]]],
        ]));
    Http::fake();

    $characters = resolve(UserCharacterService::class)->getUserCharactersWithoutAvatars();

    expect(array_column($characters, 'name'))->toBe(['Thrall'])
        ->and($characters[0]['avatarUrl'])->toBe('');
    Http::assertNothingSent();
});

test('without a valid token the account lists no character, without calling Blizzard', function (array $player): void {
    Session::put(playerSession('42', $player));
    $this->mock(BlizzardApiClient::class)->shouldNotReceive('getWithUserToken');

    expect(resolve(UserCharacterService::class)->getUserCharactersWithoutAvatars())->toBe([])
        ->and(resolve(UserCharacterService::class)->getUserCharacters())->toBe([]);
})->with([
    'expired token' => [['blizzard_token' => 'user-token', 'blizzard_token_expires_at' => '2020-01-01 00:00:00']],
    'no token' => [['blizzard_token' => null]],
]);

test('an anonymous visitor lists no character', function (): void {
    expect(resolve(UserCharacterService::class)->getUserCharacters())->toBe([]);
});

test('getUserCharacters parses multi-account response', function (): void {
    signInWithToken();

    $mock = $this->mock(BlizzardApiClient::class);
    $mock->shouldReceive('getWithUserToken')
        ->with('profile/user/wow', 'user-token')
        ->andReturn(ResponsePayload::forEndpoint('profile/user/wow', [
            'wow_accounts' => [
                [
                    'characters' => [
                        [
                            'name' => 'Thrall',
                            'realm' => ['name' => 'Hyjal', 'slug' => 'hyjal'],
                            'level' => 80,
                            'playable_class' => ['id' => 7, 'name' => 'Chaman'],
                            'playable_race' => ['id' => 2, 'name' => 'Orc'],
                            'faction' => ['name' => 'Horde'],
                        ],
                        [
                            'name' => 'Arthas',
                            'realm' => ['name' => 'Hyjal', 'slug' => 'hyjal'],
                            'level' => 70,
                            'playable_class' => ['id' => 6, 'name' => 'Chevalier de la mort'],
                            'playable_race' => ['id' => 1, 'name' => 'Humain'],
                            'faction' => ['name' => 'Alliance'],
                        ],
                    ],
                ],
            ],
        ]));

    Http::fake([
        '*/profile/wow/character/hyjal/arthas/character-media*' => Http::response([
            'assets' => [['key' => 'avatar', 'value' => 'https://render.worldofwarcraft.com/arthas.jpg']],
        ]),
        '*/profile/wow/character/hyjal/thrall/character-media*' => Http::response([
            'assets' => [['key' => 'avatar', 'value' => 'https://render.worldofwarcraft.com/thrall.jpg']],
        ]),
    ]);

    $userCharacterService = resolve(UserCharacterService::class);
    $characters = $userCharacterService->getUserCharacters();

    expect($characters)->toHaveCount(2);
    // Sorted alphabetically: Arthas before Thrall
    expect($characters[0]['name'])->toBe('Arthas');
    expect($characters[0]['className'])->toBe('Chevalier de la mort');
    expect($characters[0]['faction'])->toBe('Alliance');
    expect($characters[1]['name'])->toBe('Thrall');
    expect($characters[1]['className'])->toBe('Chaman');
});

test('getUserCharacters handles missing avatar gracefully', function (): void {
    signInWithToken();

    $mock = $this->mock(BlizzardApiClient::class);
    $mock->shouldReceive('getWithUserToken')
        ->andReturn(ResponsePayload::forEndpoint('profile/user/wow', [
            'wow_accounts' => [
                [
                    'characters' => [
                        [
                            'name' => 'Thrall',
                            'realm' => ['name' => 'Hyjal', 'slug' => 'hyjal'],
                            'level' => 80,
                            'playable_class' => ['id' => 7, 'name' => 'Chaman'],
                            'playable_race' => ['id' => 2, 'name' => 'Orc'],
                            'faction' => ['name' => 'Horde'],
                        ],
                    ],
                ],
            ],
        ]));

    Http::fake([
        '*character-media*' => Http::response([], 404),
    ]);

    $userCharacterService = resolve(UserCharacterService::class);
    $characters = $userCharacterService->getUserCharacters();

    expect($characters[0]['avatarUrl'])->toBe('');
});

// ─── getClassIcons ──────────────────────────────────────────

test('getClassIcons fetches icons and caches result', function (): void {
    $mock = $this->mock(BlizzardApiClient::class);
    $mock->shouldReceive('getAccessToken')->andReturn('service-token');

    Http::fake([
        '*/data/wow/media/playable-class/*' => Http::response([
            'assets' => [['key' => 'icon', 'value' => 'https://render.worldofwarcraft.com/icon.jpg']],
        ]),
    ]);

    $userCharacterService = resolve(UserCharacterService::class);
    $icons = $userCharacterService->getClassIcons();

    expect($icons)->toHaveCount(13); // 13 classes
    expect($icons[1])->toBe('https://render.worldofwarcraft.com/icon.jpg');
    expect(Cache::has('wow_class_icons'))->toBeTrue();
});

test('getClassIcons returns cached icons without HTTP call', function (): void {
    Cache::put('wow_class_icons', [1 => 'cached-icon'], 86400 * 30);
    Http::fake();

    $userCharacterService = resolve(UserCharacterService::class);
    $icons = $userCharacterService->getClassIcons();

    expect($icons)->toBe([1 => 'cached-icon']);
    Http::assertNothingSent();
});

test('getClassIcons skips failed responses', function (): void {
    $mock = $this->mock(BlizzardApiClient::class);
    $mock->shouldReceive('getAccessToken')->andReturn('service-token');

    Http::fake([
        '*/data/wow/media/playable-class/1*' => Http::response([
            'assets' => [['key' => 'icon', 'value' => 'https://icon1.jpg']],
        ]),
        '*/data/wow/media/playable-class/*' => Http::response([], 500),
    ]);

    $userCharacterService = resolve(UserCharacterService::class);
    $icons = $userCharacterService->getClassIcons();

    expect($icons)->toHaveKey(1);
    expect($icons[1])->toBe('https://icon1.jpg');
});

// ─── ownsCharacter ──────────────────────────────────────────

test('ownsCharacter is false for a visitor', function (): void {
    expect(resolve(UserCharacterService::class)->ownsCharacter('hyjal', 'thrall'))->toBeFalse();
});

test('ownsCharacter recognises a character stored for the account, whatever its case, without calling Blizzard', function (): void {
    Session::put(playerSession('42', ['characters' => new AccountRoster([
        new RosterCharacter(1, 'Thrall', 'Hyjal', 'hyjal', 80, 7, 2, 'HORDE'),
        new RosterCharacter(2, 'Jaina', 'Kirin Tor', 'kirin-tor', 80, 8, 1, 'ALLIANCE'),
    ])]));
    $this->mock(BlizzardApiClient::class)->shouldNotReceive('getWithUserToken');

    $userCharacterService = resolve(UserCharacterService::class);

    expect($userCharacterService->ownsCharacter('hyjal', 'thrall'))->toBeTrue()
        ->and($userCharacterService->ownsCharacter('Kirin-Tor', 'JAINA'))->toBeTrue()
        ->and($userCharacterService->ownsCharacter('hyjal', 'arthas'))->toBeFalse();
});
