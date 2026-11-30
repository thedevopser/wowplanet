<?php

declare(strict_types=1);

namespace App\Application\Services;

use App\Application\DTOs\CharacterProfileDTO;
use App\Domain\Exceptions\BlizzardUnavailableException;
use App\Domain\Exceptions\CharacterNotFoundException;
use App\Http\Localization\AppLocale;
use GuzzleHttp\Exception\ResponseException;
use Illuminate\Contracts\Cache\Repository as Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Entry point of the character sheet: what the profile service returns, minus the Blizzard
 * calls a burst of visits would repeat. A built sheet is served for a few minutes, and a
 * character Blizzard answered 404 for is not asked again for a while.
 */
final readonly class CharacterProfileLookup
{
    private const int NOT_FOUND_TTL_SECONDS = 900; // @pest-mutate-ignore

    private const string NOT_FOUND_KEY = 'character_not_found:%s:%s';

    private const int PROFILE_TTL_SECONDS = 300; // @pest-mutate-ignore

    /** Blizzard translates the names of the sheet in the language of the request. */
    private const string PROFILE_KEY = 'character_profile:%s:%s:%s';

    public function __construct(
        private CharacterProfileService $characterProfileService,
        private Cache $cache,
    ) {}

    public function find(string $realm, string $name): CharacterProfileDTO
    {
        $cached = $this->cache->get($this->profileKey($realm, $name));

        return $cached instanceof CharacterProfileDTO ? $cached : $this->refresh($realm, $name);
    }

    /**
     * Builds the sheet from Blizzard whatever the cache holds, and serves it to the next visitors.
     */
    public function refresh(string $realm, string $name): CharacterProfileDTO
    {
        $profile = $this->fetch($realm, $name);
        $this->cache->put($this->profileKey($realm, $name), $profile, self::PROFILE_TTL_SECONDS);

        return $profile;
    }

    private function profileKey(string $realm, string $name): string
    {
        return sprintf(self::PROFILE_KEY, AppLocale::current()->value, mb_strtolower($realm), mb_strtolower($name));
    }

    private function fetch(string $realm, string $name): CharacterProfileDTO
    {
        $notFoundKey = sprintf(self::NOT_FOUND_KEY, mb_strtolower($realm), mb_strtolower($name));

        if ($this->cache->get($notFoundKey) === true) {
            throw CharacterNotFoundException::on($realm, $name);
        }

        try {
            return $this->characterProfileService->getProfile($realm, $name);
        } catch (ResponseException $responseException) {
            $response = $responseException->getResponse();

            throw match ($response->getStatusCode()) {
                Response::HTTP_NOT_FOUND => $this->rememberNotFound($notFoundKey, $realm, $name),
                Response::HTTP_TOO_MANY_REQUESTS => BlizzardUnavailableException::fromRetryAfterHeader($response->getHeaderLine('Retry-After')),
                default => $responseException,
            };
        }
    }

    private function rememberNotFound(string $notFoundKey, string $realm, string $name): CharacterNotFoundException
    {
        $this->cache->put($notFoundKey, true, self::NOT_FOUND_TTL_SECONDS);

        return CharacterNotFoundException::on($realm, $name);
    }
}
