<?php

declare(strict_types=1);

use App\Application\DTOs\CharacterProfileDTO;
use App\Application\Services\CharacterProfileLookup;
use App\Application\Services\CharacterProfileService;
use App\Domain\Exceptions\BlizzardUnavailableException;
use App\Domain\Exceptions\CharacterNotFoundException;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Mockery\Expectation;

function lookupProfileDTO(): CharacterProfileDTO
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
        avatarUrl: '',
        classIconUrl: '',
        collections: [],
        mountsCount: 0,
        petsCount: 0,
    );
}

/**
 * @param  array<string, string>  $headers
 */
function blizzardAnswered(int $status, array $headers = []): ClientException|ServerException
{
    $request = new Request('GET', 'profile/wow/character/ravencrest/varimâ');
    $response = new Response($status, $headers);

    return $status >= 500
        ? new ServerException('Blizzard answered '.$status, $request, $response)
        : new ClientException('Blizzard answered '.$status, $request, $response);
}

function expectProfileCalls(int $times, Throwable|CharacterProfileDTO $outcome): void
{
    $service = test()->mock(CharacterProfileService::class);
    /** @var Expectation $expectation */
    $expectation = $service->shouldReceive('getProfile')->times($times);

    $outcome instanceof Throwable
        ? $expectation->andThrow($outcome)
        : $expectation->andReturn($outcome);
}

function attemptLookup(string $realm = 'ravencrest', string $name = 'varimâ'): ?Throwable
{
    try {
        resolve(CharacterProfileLookup::class)->find($realm, $name);
    } catch (Throwable $throwable) {
        return $throwable;
    }

    return null;
}

test('a character Blizzard does not know is reported as not found', function (): void {
    expectProfileCalls(1, blizzardAnswered(404));

    expect(attemptLookup())->toBeInstanceOf(CharacterNotFoundException::class);
});

test('a character Blizzard does not know is not asked again within fifteen minutes', function (): void {
    expectProfileCalls(1, blizzardAnswered(404));

    attemptLookup();
    $this->travel(14)->minutes();

    expect(attemptLookup())->toBeInstanceOf(CharacterNotFoundException::class);
});

test('a character Blizzard does not know is asked again after fifteen minutes', function (): void {
    expectProfileCalls(2, blizzardAnswered(404));

    attemptLookup();
    $this->travel(16)->minutes();

    expect(attemptLookup())->toBeInstanceOf(CharacterNotFoundException::class);
});

test('the memory of a missing character ignores the case of the url', function (): void {
    expectProfileCalls(1, blizzardAnswered(404));

    attemptLookup('ravencrest', 'varimâ');

    expect(attemptLookup('Ravencrest', 'VARIMÂ'))->toBeInstanceOf(CharacterNotFoundException::class);
});

test('the memory of a missing character survives a round trip through Redis', function (): void {
    useRedisCache();
    expectProfileCalls(1, blizzardAnswered(404));

    attemptLookup();

    expect(attemptLookup())->toBeInstanceOf(CharacterNotFoundException::class);
});

test('another Blizzard failure is passed on and not remembered', function (int $status): void {
    expectProfileCalls(2, blizzardAnswered($status));

    expect(attemptLookup())->not->toBeInstanceOf(CharacterNotFoundException::class)
        ->and(attemptLookup())->not->toBeInstanceOf(CharacterNotFoundException::class);
})->with([403, 500, 503]);

test('a network failure is passed on and not remembered', function (): void {
    expectProfileCalls(2, new RuntimeException('Connection timed out'));

    expect(attemptLookup())->toBeInstanceOf(RuntimeException::class)
        ->and(attemptLookup())->toBeInstanceOf(RuntimeException::class);
});

test('a character Blizzard knows is returned as built by the profile service', function (): void {
    $profile = lookupProfileDTO();
    expectProfileCalls(1, $profile);

    expect(resolve(CharacterProfileLookup::class)->find('hyjal', 'thrall'))->toBe($profile);
});

test('a saturated Blizzard is reported as unavailable, with the delay it asks for', function (): void {
    expectProfileCalls(1, blizzardAnswered(429, ['Retry-After' => '12']));

    $unavailable = attemptLookup();

    expect($unavailable)->toBeInstanceOf(BlizzardUnavailableException::class)
        ->and($unavailable->retryAfterSeconds())->toBe(12);
});

test('a saturated Blizzard that gives no usable delay is retried after a default one', function (array $headers): void {
    expectProfileCalls(1, blizzardAnswered(429, $headers));

    $unavailable = attemptLookup();

    expect($unavailable)->toBeInstanceOf(BlizzardUnavailableException::class)
        ->and($unavailable->retryAfterSeconds())->toBe(BlizzardUnavailableException::DEFAULT_RETRY_AFTER_SECONDS);
})->with([
    'no header' => [[]],
    'a date' => [['Retry-After' => 'Wed, 21 Oct 2026 07:28:00 GMT']],
    'zero' => [['Retry-After' => '0']],
    'negative' => [['Retry-After' => '-5']],
]);

test('a saturated Blizzard is asked again on the next visit', function (): void {
    expectProfileCalls(2, blizzardAnswered(429));

    expect(attemptLookup())->toBeInstanceOf(BlizzardUnavailableException::class)
        ->and(attemptLookup())->toBeInstanceOf(BlizzardUnavailableException::class);
});

test('the sheet always comes from Blizzard, its owner wanting a fresh loot at once', function (): void {
    expectProfileCalls(2, lookupProfileDTO());
    $lookup = resolve(CharacterProfileLookup::class);

    $lookup->find('hyjal', 'thrall');
    $lookup->find('hyjal', 'thrall');
});
