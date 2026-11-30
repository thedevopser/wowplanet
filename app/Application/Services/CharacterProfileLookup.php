<?php

declare(strict_types=1);

namespace App\Application\Services;

use App\Application\DTOs\CharacterProfileDTO;
use App\Domain\Exceptions\CharacterNotFoundException;
use GuzzleHttp\Exception\ResponseException;
use Illuminate\Contracts\Cache\Repository as Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Entry point of the character sheet: what the profile service returns, minus the Blizzard
 * calls that cannot succeed. A character Blizzard answered 404 for is not asked again for a while.
 */
final readonly class CharacterProfileLookup
{
    private const int NOT_FOUND_TTL_SECONDS = 900; // @pest-mutate-ignore

    private const string NOT_FOUND_KEY = 'character_not_found:%s:%s';

    public function __construct(
        private CharacterProfileService $characterProfileService,
        private Cache $cache,
    ) {}

    public function find(string $realm, string $name): CharacterProfileDTO
    {
        $notFoundKey = sprintf(self::NOT_FOUND_KEY, mb_strtolower($realm), mb_strtolower($name));

        if ($this->cache->has($notFoundKey)) {
            throw CharacterNotFoundException::on($realm, $name);
        }

        try {
            return $this->characterProfileService->getProfile($realm, $name);
        } catch (ResponseException $responseException) {
            throw_if($responseException->getResponse()->getStatusCode() !== Response::HTTP_NOT_FOUND, $responseException);

            $this->cache->put($notFoundKey, true, self::NOT_FOUND_TTL_SECONDS);

            throw CharacterNotFoundException::on($realm, $name);
        }
    }
}
