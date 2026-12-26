<?php

declare(strict_types=1);

namespace App\Application\Player;

use App\Infrastructure\Blizzard\BlizzardApiClient;
use App\Infrastructure\Blizzard\Responses\Exceptions\BlizzardContractException;
use App\Infrastructure\Blizzard\Responses\ResponsePayload;
use GuzzleHttp\Exception\GuzzleException;
use JsonException;

/**
 * Reads the characters of the account through the Blizzard client, which applies the
 * rate limit and the hourly budget.
 */
final readonly class AccountRosterReader
{
    private const string ENDPOINT = 'profile/user/wow';

    public function __construct(private BlizzardApiClient $blizzardApiClient) {}

    /**
     * @throws GuzzleException
     * @throws BlizzardContractException
     * @throws JsonException
     */
    public function read(#[\SensitiveParameter] string $userToken): AccountRoster
    {
        $profile = $this->blizzardApiClient->getWithUserToken(self::ENDPOINT, $userToken);

        return new AccountRoster(array_merge(...array_map($this->accountCharacters(...), $profile->objectList('wow_accounts'))));
    }

    /**
     * @return list<RosterCharacter>
     */
    private function accountCharacters(ResponsePayload $account): array
    {
        return array_map($this->character(...), $account->objectList('characters'));
    }

    private function character(ResponsePayload $responsePayload): RosterCharacter
    {
        $realm = $responsePayload->optionalObject('realm');
        $playableClass = $responsePayload->optionalObject('playable_class');
        $playableRace = $responsePayload->optionalObject('playable_race');
        $faction = $responsePayload->optionalObject('faction');

        return new RosterCharacter(
            id: $responsePayload->requiredInt('id'),
            name: $responsePayload->lenientString('name') ?? '',
            realm: $realm?->optionalString('name') ?? '',
            realmSlug: $realm?->optionalString('slug') ?? '',
            level: $responsePayload->optionalInt('level') ?? 0,
            classId: $playableClass?->optionalInt('id') ?? 0,
            raceId: $playableRace?->optionalInt('id') ?? 0,
            faction: $faction?->optionalString('type') ?? '',
        );
    }
}
