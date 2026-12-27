<?php

declare(strict_types=1);

use App\Application\Player\AccountRoster;
use App\Application\Player\RosterCharacter;
use App\Application\Services\TaleboundAccountService;
use App\Domain\ValueObjects\TaleboundRewardKind;
use App\Infrastructure\Blizzard\BlizzardApiClient;
use App\Infrastructure\Blizzard\Responses\ResponsePayload;
use App\Models\WowAchievement;
use App\Models\WowTaleboundReward;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use Illuminate\Support\Facades\Session;
use Mockery\MockInterface;

const ACCOUNT_TOKEN = 'user-token';

/**
 * @param  list<array{name: string, realm: string, level: int}>  $characters
 */
function accountCharacters(array $characters): array
{
    return ['wow_accounts' => [['characters' => array_map(static fn (array $character): array => [
        'name' => $character['name'],
        'realm' => ['name' => $character['realm'], 'slug' => mb_strtolower($character['realm'])],
        'level' => $character['level'],
    ], $characters)]]];
}

/**
 * Answers the account calls made with the session token, by endpoint; an endpoint mapped to
 * null fails as Blizzard would, an unmapped one answers an empty object.
 *
 * @param  array<string, array<string, mixed>|null>  $answers
 */
function answerAccount(MockInterface $client, array $answers, int &$characterListings = 0): void
{
    $client->shouldReceive('getWithUserToken')
        ->with(Mockery::type('string'), ACCOUNT_TOKEN)
        ->andReturnUsing(function (string $endpoint) use ($answers, &$characterListings): ResponsePayload {
            if ($endpoint === 'profile/user/wow') {
                $characterListings++;
            }

            $answer = array_key_exists($endpoint, $answers) ? $answers[$endpoint] : [];
            throw_if($answer === null, ConnectException::class, 'Connection refused', new Request('GET', $endpoint));

            return ResponsePayload::forEndpoint($endpoint, $answer);
        });
}

/**
 * @param  array<string, array<string, mixed>|null>  $answers
 */
function answerCharacter(MockInterface $client, array $answers): void
{
    $client->shouldReceive('getResponse')
        ->andReturnUsing(function (string $endpoint) use ($answers): ResponsePayload {
            $answer = array_key_exists($endpoint, $answers) ? $answers[$endpoint] : [];
            throw_if($answer === null, ConnectException::class, 'Connection refused', new Request('GET', $endpoint));

            return ResponsePayload::forEndpoint($endpoint, $answer);
        });
}

function signIn(string $bnetUserId = '42'): void
{
    Session::put(playerSession($bnetUserId, ['blizzard_token' => ACCOUNT_TOKEN, 'blizzard_token_expires_at' => now()->addDay()]));
}

beforeEach(function (): void {
    /** @var BlizzardApiClient&MockInterface $client */
    $client = $this->mock(BlizzardApiClient::class);
    $this->client = $client;

    WowTaleboundReward::factory()->create(['kind' => TaleboundRewardKind::Mount, 'blizzard_id' => 3000]);
    WowTaleboundReward::factory()->create(['kind' => TaleboundRewardKind::Pet, 'blizzard_id' => 5171]);
    WowTaleboundReward::factory()->create(['kind' => TaleboundRewardKind::Toy, 'blizzard_id' => 1793]);
    WowTaleboundReward::factory()->create(['kind' => TaleboundRewardKind::Title, 'blizzard_id' => 813, 'achievement_id' => 64139]);
    WowAchievement::factory()->create(['id' => 64139, 'category_name_en' => 'Talebound']);
});

test('a visitor who is not signed in gets nothing', function (): void {
    expect(resolve(TaleboundAccountService::class)->get())->toBe(['status' => 'unauthenticated']);
});

test('the collections come from the account, the achievements and titles from its highest level character', function (): void {
    signIn();
    answerAccount($this->client, [
        'profile/user/wow' => accountCharacters([['name' => 'Alt', 'realm' => 'Hyjal', 'level' => 70], ['name' => 'Main', 'realm' => 'Dalaran', 'level' => 90]]),
        'profile/user/wow/collections/mounts' => ['mounts' => [['mount' => ['id' => 3000]]]],
        'profile/user/wow/collections/pets' => ['pets' => [['species' => ['id' => 5171]]]],
        'profile/user/wow/collections/toys' => ['toys' => []],
    ]);
    answerCharacter($this->client, [
        'profile/wow/character/dalaran/main/achievements' => ['achievements' => [['id' => 64139, 'completed_timestamp' => 1_733_000_000_000]]],
        'profile/wow/character/dalaran/main/titles' => ['titles' => [['id' => 813]]],
    ]);

    $result = resolve(TaleboundAccountService::class)->get();

    expect($result['status'])->toBe('ready')
        ->and(array_column($result['data']['talebound']['kinds'], 'owned', 'kind'))->toBe(['mount' => 1, 'pet' => 1, 'toy' => 0, 'title' => 1])
        ->and($result['data']['talebound']['achievements']['completed'])->toBe(1);
});

test('a call that fails leaves its kind unavailable without failing the view', function (): void {
    signIn();
    answerAccount($this->client, [
        'profile/user/wow' => accountCharacters([['name' => 'Main', 'realm' => 'Dalaran', 'level' => 90]]),
        'profile/user/wow/collections/toys' => null,
    ]);
    answerCharacter($this->client, ['profile/wow/character/dalaran/main/titles' => null]);

    $kinds = resolve(TaleboundAccountService::class)->get()['data']['talebound']['kinds'];

    expect(array_column($kinds, 'available', 'kind'))->toBe(['mount' => true, 'pet' => true, 'toy' => false, 'title' => false]);
});

test('an account without any character has its achievements and titles unavailable', function (): void {
    signIn();
    answerAccount($this->client, ['profile/user/wow' => accountCharacters([])]);
    $this->client->shouldNotReceive('getResponse');

    $data = resolve(TaleboundAccountService::class)->get()['data'];

    expect($data['talebound']['achievements']['available'])->toBeFalse()
        ->and(array_column($data['talebound']['kinds'], 'available', 'kind')['title'])->toBeFalse();
});

test('the view is kept for the account and read once, until it is refreshed', function (): void {
    signIn();
    $listings = 0;
    answerAccount($this->client, ['profile/user/wow' => accountCharacters([])], $listings);
    $service = resolve(TaleboundAccountService::class);

    $service->get();
    $service->get();
    $service->refresh();
    $service->get();

    expect($listings)->toBe(2);
});

test('each account and each language has its own view', function (): void {
    $listings = 0;
    answerAccount($this->client, ['profile/user/wow' => accountCharacters([])], $listings);
    $service = resolve(TaleboundAccountService::class);

    signIn('42');
    $service->get();
    signIn('43');
    $service->get();
    app()->setLocale('en');
    $service->get();

    expect($listings)->toBe(3);
});

function signInWithExpiredToken(): void
{
    Session::put(playerSession('42', [
        'blizzard_token' => ACCOUNT_TOKEN,
        'blizzard_token_expires_at' => now()->subHour(),
        'characters' => new AccountRoster([new RosterCharacter(1, 'Main', 'Dalaran', 'dalaran', 90, 7, 2, 'HORDE')]),
    ]));
    test()->client->shouldReceive('getRegion')->andReturn('eu');
    test()->client->shouldReceive('get')->andReturn([]);
}

test('without a valid token the collections are unavailable and the character is still read', function (): void {
    signInWithExpiredToken();
    $this->client->shouldNotReceive('getWithUserToken');
    answerCharacter($this->client, [
        'profile/wow/character/dalaran/main/achievements' => ['achievements' => [['id' => 64139, 'completed_timestamp' => 1_733_000_000_000]]],
        'profile/wow/character/dalaran/main/titles' => ['titles' => [['id' => 813]]],
    ]);

    $talebound = resolve(TaleboundAccountService::class)->get()['data']['talebound'];

    expect(array_column($talebound['kinds'], 'available', 'kind'))->toBe(['mount' => false, 'pet' => false, 'toy' => false, 'title' => true])
        ->and($talebound['achievements']['completed'])->toBe(1);
});

test('the view read without a valid token gives way to the full one as soon as the token is refreshed', function (): void {
    signInWithExpiredToken();
    answerCharacter($this->client, []);
    resolve(TaleboundAccountService::class)->get();

    signIn();
    app()->forgetScopedInstances();
    answerAccount($this->client, ['profile/user/wow/collections/mounts' => ['mounts' => [['mount' => ['id' => 3000]]]]]);

    $kinds = resolve(TaleboundAccountService::class)->get()['data']['talebound']['kinds'];

    expect(array_column($kinds, 'available', 'kind')['mount'])->toBeTrue();
});

test('a full view already kept is still served once the token has expired', function (): void {
    signIn();
    answerAccount($this->client, ['profile/user/wow/collections/mounts' => ['mounts' => [['mount' => ['id' => 3000]]]]]);
    resolve(TaleboundAccountService::class)->get();

    signInWithExpiredToken();
    app()->forgetScopedInstances();

    $kinds = resolve(TaleboundAccountService::class)->get()['data']['talebound']['kinds'];

    expect(array_column($kinds, 'owned', 'kind')['mount'])->toBe(1);
});
