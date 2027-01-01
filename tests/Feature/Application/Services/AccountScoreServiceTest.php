<?php

declare(strict_types=1);

use App\Application\DTOs\AccountScoreProgress;
use App\Application\DTOs\CharacterProfileDTO;
use App\Application\Services\AccountScoreService;
use App\Application\Services\CharacterProfileService;
use App\Application\Services\Progress\ProfessionProgressAggregator;
use App\Application\Services\Progress\QuestProgressAggregator;
use App\Application\Services\UserCharacterService;
use App\Domain\ValueObjects\CompletionScore;
use App\Domain\ValueObjects\ExpansionId;
use App\Domain\ValueObjects\ScoreWeights;
use App\Infrastructure\Blizzard\Responses\Profile\CharacterProfessionsResponse;
use App\Infrastructure\Blizzard\Responses\ResponsePayload;
use App\Models\WowProfession;
use App\Models\WowQuest;
use App\Models\WowRecipe;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Mockery\Expectation;

test('it returns unauthenticated when no session', function (): void {
    $this->mock(UserCharacterService::class);
    $this->mock(CharacterProfileService::class);

    $accountScoreService = resolve(AccountScoreService::class);
    $result = $accountScoreService->getOrCompute();

    expect($result)->toHaveKey('status', 'unauthenticated');
});

test('it returns cached result when available', function (): void {
    $this->mock(UserCharacterService::class);
    $this->mock(CharacterProfileService::class);

    Session::put(playerSession());

    $cachedData = [
        'collections' => [],
        'mounts' => [],
        'pets' => [],
        'decor' => [],
        'professions' => [],
        'mountsCount' => 5,
        'petsCount' => 3,
        'decorCount' => 2,
        'characterCount' => 1,
        'errors' => [],
        'cachedAt' => now()->toISOString(),
    ];

    Cache::put('account_score:v'.ScoreWeights::VERSION.':'.AccountScoreService::RESULT_SHAPE.':42', $cachedData, 86400);

    $accountScoreService = resolve(AccountScoreService::class);
    $result = $accountScoreService->getOrCompute();

    expect($result)->toHaveKey('status', 'ready')
        ->and($result)->toHaveKey('data')
        ->and($result['data']['mountsCount'])->toBe(5);
});

test('it starts computing when no cache', function (): void {
    $mockUserCharService = $this->mock(UserCharacterService::class);
    /** @var Expectation $charsExp */
    $charsExp = $mockUserCharService->shouldReceive('getUserCharacters');
    $charsExp->once()->andReturn([
        ['realmSlug' => 'hyjal', 'name' => 'Thrall'],
        ['realmSlug' => 'hyjal', 'name' => 'Jaina'],
    ]);

    $mockProfileService = $this->mock(CharacterProfileService::class);
    /** @var Expectation $profileExp */
    $profileExp = $mockProfileService->shouldReceive('getProfile');
    $profileExp->once()->andReturn(new CharacterProfileDTO(
        name: 'Thrall',
        realm: 'Hyjal',
        race: 'Orc',
        class: 'Chaman',
        classId: 7,
        level: 80,
        ilvl: 600,
        faction: 'Horde',
        avatarUrl: '',
        classIconUrl: '',
        collections: [],
        mountsCount: 0,
        petsCount: 0,
    ));

    Session::put(playerSession());

    $accountScoreService = resolve(AccountScoreService::class);
    $result = $accountScoreService->getOrCompute();

    expect($result)->toHaveKey('status', 'computing')
        ->and($result)->toHaveKey('progress')
        ->and($result['progress']['total'])->toBe(2)
        ->and($result['progress']['loaded'])->toBe(1);
});

test('it invalidates cache', function (): void {
    $this->mock(UserCharacterService::class);
    $this->mock(CharacterProfileService::class);

    Session::put(playerSession());

    Cache::put('account_score:v'.ScoreWeights::VERSION.':'.AccountScoreService::RESULT_SHAPE.':42', ['some' => 'data'], 86400);
    Cache::put('account_score:v'.ScoreWeights::VERSION.':'.AccountScoreService::RESULT_SHAPE.':42:progress', ['some' => 'progress'], 3600);

    $accountScoreService = resolve(AccountScoreService::class);
    $accountScoreService->invalidate();

    expect(Cache::get('account_score:v'.ScoreWeights::VERSION.':'.AccountScoreService::RESULT_SHAPE.':42'))->toBeNull()
        ->and(Cache::get('account_score:v'.ScoreWeights::VERSION.':'.AccountScoreService::RESULT_SHAPE.':42:progress'))->toBeNull();
});

test('it attaches the computed score to the finalized payload', function (): void {
    $mockUserCharService = $this->mock(UserCharacterService::class);
    /** @var Expectation $charsExp */
    $charsExp = $mockUserCharService->shouldReceive('getUserCharacters');
    $charsExp->once()->andReturn([['realmSlug' => 'hyjal', 'name' => 'Thrall']]);

    $mockProfileService = $this->mock(CharacterProfileService::class);
    /** @var Expectation $profileExp */
    $profileExp = $mockProfileService->shouldReceive('getProfile');
    $profileExp->once()->andReturn(new CharacterProfileDTO(
        name: 'Thrall',
        realm: 'Hyjal',
        race: 'Orc',
        class: 'Chaman',
        classId: 7,
        level: 80,
        ilvl: 600,
        faction: 'Horde',
        avatarUrl: '',
        classIconUrl: '',
        collections: [],
        mountsCount: 0,
        petsCount: 0,
        mounts: [
            ['id' => 1, 'name' => 'A', 'is_completed' => true],
            ['id' => 2, 'name' => 'B', 'is_completed' => false],
        ],
        appearances: [['slot' => 'HEAD', 'category' => 'armor', 'total' => 100, 'completed' => 25]],
    ));

    Session::put(playerSession());

    $result = resolve(AccountScoreService::class)->getOrCompute();

    /** @var CompletionScore $score */
    $score = $result['data']['score'];

    // Seules montures (50 %) et garde-robe (25 %) sont applicables.
    $weights = ScoreWeights::WEIGHTS;
    $expected = round(
        (50 * $weights['mounts'] + 25 * $weights['transmog']) / ($weights['mounts'] + $weights['transmog']),
        1,
    );

    expect($result['status'])->toBe('ready')
        ->and($score->version)->toBe(ScoreWeights::VERSION)
        ->and($score->global)->toBe($expected)
        ->and($score->dimensions)->toHaveCount(count($weights));
});

function accountScoreProfile(string $name, int $mountsDone = 0): CharacterProfileDTO
{
    return new CharacterProfileDTO(
        name: $name, realm: 'Hyjal', race: 'Orc', class: 'Chaman', classId: 7, level: 80, ilvl: 600,
        faction: 'Horde', avatarUrl: '', classIconUrl: '', collections: [], mountsCount: 0, petsCount: 0,
        mounts: [['id' => 1, 'name' => 'Loup', 'is_completed' => $mountsDone > 0]],
    );
}

/**
 * @param  list<array{realmSlug: string, name: string}>  $characters
 * @param  array<string, CharacterProfileDTO|Throwable>  $profilesByName
 */
function accountScoreServiceFor(array $characters, array $profilesByName): AccountScoreService
{
    $mock = Mockery::mock(UserCharacterService::class);
    app()->instance(UserCharacterService::class, $mock);
    $mock->allows('getUserCharacters')->andReturn($characters);

    $profileService = Mockery::mock(CharacterProfileService::class);
    app()->instance(CharacterProfileService::class, $profileService);
    $profileService->allows('getProfile')->andReturnUsing(function (string $realm, string $name) use ($profilesByName): CharacterProfileDTO {
        $profile = $profilesByName[$name];
        throw_if($profile instanceof Throwable, $profile);

        return $profile;
    });

    Session::put(playerSession());

    return resolve(AccountScoreService::class);
}

function accountScoreCacheKey(): string
{
    return 'account_score:v'.ScoreWeights::VERSION.':'.AccountScoreService::RESULT_SHAPE.':42';
}

test('a result cached before the characters were kept is computed again, not read back', function (): void {
    $accountScoreService = accountScoreServiceFor([['realmSlug' => 'hyjal', 'name' => 'Thrall']], ['thrall' => accountScoreProfile('Thrall', 1)]);
    Cache::put('account_score:v'.ScoreWeights::VERSION.':42', ['mountsCount' => 99], 86400);

    $result = $accountScoreService->getOrCompute();

    expect($result['status'])->toBe('ready')
        ->and($result['data']['characters'] ?? null)->toBe([['name' => 'Thrall', 'faction' => 'Horde']]);
});

test('an account without character is ready with no data', function (): void {
    $result = accountScoreServiceFor([], [])->getOrCompute();

    expect($result)->toBe(['status' => 'ready', 'data' => null]);
});

test('each call loads one more character and resumes where the previous one stopped', function (): void {
    $accountScoreService = accountScoreServiceFor([
        ['realmSlug' => 'hyjal', 'name' => 'Thrall'],
        ['realmSlug' => 'hyjal', 'name' => 'Jaina'],
        ['realmSlug' => 'hyjal', 'name' => 'Varian'],
    ], [
        'thrall' => accountScoreProfile('Thrall', 1),
        'jaina' => accountScoreProfile('Jaina'),
        'varian' => accountScoreProfile('Varian'),
    ]);

    $first = $accountScoreService->getOrCompute();
    $second = $accountScoreService->getOrCompute();
    $third = $accountScoreService->getOrCompute();

    expect($first)->toBe(['status' => 'computing', 'progress' => ['loaded' => 1, 'errors' => 0, 'total' => 3, 'current' => 'Jaina']])
        ->and($second)->toBe(['status' => 'computing', 'progress' => ['loaded' => 2, 'errors' => 0, 'total' => 3, 'current' => 'Varian']])
        ->and($third['status'])->toBe('ready')
        ->and($third['data']['characterCount'])->toBe(3)
        ->and($third['data']['mountsCount'])->toBe(1);
});

test('the finished result is cached and the progress is dropped', function (): void {
    $accountScoreService = accountScoreServiceFor([['realmSlug' => 'hyjal', 'name' => 'Thrall']], ['thrall' => accountScoreProfile('Thrall')]);

    $result = $accountScoreService->getOrCompute();

    expect(Cache::get(accountScoreCacheKey()))->toBe($result['data'])
        ->and(Cache::has(accountScoreCacheKey().':progress'))->toBeFalse()
        ->and($accountScoreService->getOrCompute())->toBe(['status' => 'ready', 'data' => $result['data']]);
});

test('a character that fails to load is counted as an error and the next one is announced', function (): void {
    Log::spy();

    $accountScoreService = accountScoreServiceFor([
        ['realmSlug' => 'hyjal', 'name' => 'Arthas'],
        ['realmSlug' => 'hyjal', 'name' => 'Thrall'],
        ['realmSlug' => 'hyjal', 'name' => 'Jaina'],
    ], [
        'arthas' => new RuntimeException('Blizzard 503'),
        'thrall' => accountScoreProfile('Thrall'),
        'jaina' => accountScoreProfile('Jaina'),
    ]);

    expect($accountScoreService->getOrCompute())->toBe(['status' => 'computing', 'progress' => ['loaded' => 0, 'errors' => 1, 'total' => 3, 'current' => 'Thrall']])
        ->and($accountScoreService->getOrCompute())->toBe(['status' => 'computing', 'progress' => ['loaded' => 1, 'errors' => 1, 'total' => 3, 'current' => 'Jaina']]);

    Log::shouldHaveReceived('warning')->once()->with('Account score: failed to load character', [
        'character' => 'Arthas',
        'realm' => 'hyjal',
        'error' => 'Blizzard 503',
    ]);
});

test('a last character that fails still finishes the account, with the error listed', function (): void {
    $accountScoreService = accountScoreServiceFor([
        ['realmSlug' => 'hyjal', 'name' => 'Thrall'],
        ['realmSlug' => 'hyjal', 'name' => 'Arthas'],
    ], [
        'thrall' => accountScoreProfile('Thrall'),
        'arthas' => new RuntimeException('Blizzard 503'),
    ]);

    $accountScoreService->getOrCompute();

    $result = $accountScoreService->getOrCompute();

    expect($result['status'])->toBe('ready')
        ->and($result['data']['characterCount'])->toBe(1)
        ->and($result['data']['errors'])->toBe(['Arthas']);
});

test('a progress found in cache is resumed without asking the character list again', function (): void {
    $progress = new AccountScoreProgress([
        ['realmSlug' => 'hyjal', 'name' => 'Thrall'],
        ['realmSlug' => 'hyjal', 'name' => 'Jaina'],
    ]);
    $progress->mergeProfile(accountScoreProfile('Thrall'));

    $accountScoreService = accountScoreServiceFor([], ['jaina' => accountScoreProfile('Jaina')]);
    Cache::put(accountScoreCacheKey().':progress', $progress, 3600);

    $result = $accountScoreService->getOrCompute();

    expect($result['status'])->toBe('ready')
        ->and($result['data']['characterCount'])->toBe(2);
});

test('a finished progress left in cache is finalized without loading anyone', function (): void {
    $progress = new AccountScoreProgress([['realmSlug' => 'hyjal', 'name' => 'Thrall']]);
    $progress->mergeProfile(accountScoreProfile('Thrall'));

    $accountScoreService = accountScoreServiceFor([], []);
    Cache::put(accountScoreCacheKey().':progress', $progress, 3600);

    $result = $accountScoreService->getOrCompute();

    expect($result['status'])->toBe('ready')
        ->and($result['data']['characterCount'])->toBe(1)
        ->and(Cache::has(accountScoreCacheKey().':progress'))->toBeFalse();
});

test('a resumed progress skips the characters already failed as well as those already loaded', function (): void {
    $progress = new AccountScoreProgress([
        ['realmSlug' => 'hyjal', 'name' => 'Arthas'],
        ['realmSlug' => 'hyjal', 'name' => 'Thrall'],
        ['realmSlug' => 'hyjal', 'name' => 'Jaina'],
    ]);
    $progress->errors[] = 'Arthas';
    $progress->mergeProfile(accountScoreProfile('Thrall'));

    $accountScoreService = accountScoreServiceFor([], [
        'arthas' => new RuntimeException('Blizzard 503'),
        'thrall' => new RuntimeException('already loaded'),
        'jaina' => accountScoreProfile('Jaina'),
    ]);
    Cache::put(accountScoreCacheKey().':progress', $progress, 3600);

    $result = $accountScoreService->getOrCompute();

    expect($result['status'])->toBe('ready')
        ->and($result['data']['characterCount'])->toBe(2)
        ->and($result['data']['errors'])->toBe(['Arthas']);
});

test('the score follows the player from one session to another, and no one else', function (): void {
    $accountScoreService = accountScoreServiceFor([['realmSlug' => 'hyjal', 'name' => 'Thrall']], ['thrall' => accountScoreProfile('Thrall', 1)]);
    $computed = $accountScoreService->getOrCompute();

    Session::migrate();
    app()->forgetScopedInstances();
    $elsewhere = resolve(AccountScoreService::class)->getOrCompute();
    Session::put(playerSession('43'));

    expect($elsewhere)->toBe($computed)
        ->and(Cache::has(accountScoreCacheKey()))->toBeTrue()
        ->and(Cache::has(str_replace(':42', ':43', accountScoreCacheKey())))->toBeFalse();
});

test('invalidating the score of a visitor changes nothing', function (): void {
    $accountScoreService = accountScoreServiceFor([], []);
    Cache::put(accountScoreCacheKey(), ['mountsCount' => 5], 86400);
    Session::flush();

    $accountScoreService->invalidate();

    expect(Cache::has(accountScoreCacheKey()))->toBeTrue();
});

/**
 * A character who did some of the unclassified quests and knows some of the unclassified recipes.
 *
 * @param  list<int>  $completedQuestIds
 * @param  list<int>  $knownRecipeIds
 */
function unclassifiedProgressProfile(string $name, array $completedQuestIds, array $knownRecipeIds): CharacterProfileDTO
{
    $professions = ['primaries' => [[
        'profession' => ['id' => 171, 'name' => 'Alchemy'],
        'tiers' => [['tier' => ['name' => 'Classic'], 'known_recipes' => array_map(static fn (int $id): array => ['id' => $id], $knownRecipeIds)]],
    ]], 'secondaries' => []];

    return new CharacterProfileDTO(
        name: $name, realm: 'Hyjal', race: 'Orc', class: 'Chaman', classId: 7, level: 80, ilvl: 600,
        faction: 'Horde', avatarUrl: '', classIconUrl: '', collections: array_map(static fn (array $quests): array => [
            'quests' => $quests,
            'achievements' => ['total' => 0, 'completed' => 0, 'categories' => []],
            'reputations' => ['total' => 0, 'completed' => 0, 'factions' => []],
        ], (new QuestProgressAggregator)->aggregate($completedQuestIds, 'Horde')), mountsCount: 0, petsCount: 0,
        professions: (new ProfessionProgressAggregator)->aggregate(
            CharacterProfessionsResponse::fromPayload(ResponsePayload::forEndpoint('professions', $professions)),
            'Horde',
        ),
    );
}

test('the unclassified quests and recipes of two characters count once in the totals and the score of the account', function (): void {
    WowProfession::factory()->create(['id' => 171]);

    foreach ([1, 2, 3, 4] as $id) {
        WowQuest::factory()->create(['id' => $id, 'expansion_id' => ExpansionId::UNCLASSIFIED, 'zone_name' => 'Azsuna', 'faction' => null, 'is_active' => true]);
        WowRecipe::factory()->create(['id' => $id, 'name_fr' => 'Recette '.$id, 'profession_id' => 171, 'expansion_id' => ExpansionId::UNCLASSIFIED, 'category_name' => 'Potions', 'is_active' => true]);
    }

    $accountScoreService = accountScoreServiceFor([
        ['realmSlug' => 'hyjal', 'name' => 'Thrall'],
        ['realmSlug' => 'hyjal', 'name' => 'Jaina'],
    ], [
        'thrall' => unclassifiedProgressProfile('Thrall', [1, 2], [1]),
        'jaina' => unclassifiedProgressProfile('Jaina', [2, 3], [1]),
    ]);
    $accountScoreService->getOrCompute();

    $data = $accountScoreService->getOrCompute()['data'];
    $dimensions = collect($data['score']->dimensions)->keyBy('key');

    expect($data['collections'][ExpansionId::UNCLASSIFIED]['quests'])->toMatchArray(['total' => 4, 'completed' => 3])
        ->and($data['professions'][0]['expansions'][ExpansionId::UNCLASSIFIED])->toMatchArray(['total' => 4, 'completed' => 1])
        ->and($dimensions['quests']->total)->toBe(4)
        ->and($dimensions['quests']->score)->toBe(75.0)
        ->and($dimensions['professions']->total)->toBe(4)
        ->and($dimensions['professions']->score)->toBe(25.0);
});
