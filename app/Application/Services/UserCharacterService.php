<?php

declare(strict_types=1);

namespace App\Application\Services;

use App\Application\Player\CurrentPlayer;
use App\Application\Player\RosterCharacter;
use App\Infrastructure\Blizzard\BlizzardApiClient;
use App\Infrastructure\Blizzard\Responses\ResponsePayload;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * @phpstan-type AccountCharacter array{name: string, realm: string, realmSlug: string, level: int, classId: int, className: string, raceId: int, raceName: string, faction: string, avatarUrl: string}
 */
class UserCharacterService
{
    private readonly string $region;

    public function __construct(
        private readonly BlizzardApiClient $blizzardApiClient,
        private readonly CurrentPlayer $currentPlayer,
        private readonly PlayableNameService $playableNameService,
    ) {
        /** @var string $region */
        $region = config('services.blizzard.region', 'eu');
        $this->region = $region;
    }

    public function isAuthenticated(): bool
    {
        return $this->currentPlayer->isIdentified();
    }

    public function logout(): void
    {
        $this->currentPlayer->forget();
    }

    /**
     * Decided on the characters stored at the last login: a character page costs no
     * Blizzard call to know whether it can offer the owner's actions.
     */
    public function ownsCharacter(string $realmSlug, string $name): bool
    {
        return $this->currentPlayer->roster()->owns($realmSlug, $name);
    }

    /**
     * Without a valid token, the characters stored at the last login stand for the account,
     * without the avatars, which are not stored.
     *
     * @return list<AccountCharacter>
     */
    public function getUserCharacters(): array
    {
        $token = $this->currentPlayer->userToken();

        return $token === null ? $this->storedCharacters() : $this->fetchAvatars($this->getUserCharactersWithoutAvatars(), $token);
    }

    /**
     * The characters of the account in a single call, without the one-per-character avatar.
     *
     * @return list<AccountCharacter>
     */
    public function getUserCharactersWithoutAvatars(): array
    {
        $token = $this->currentPlayer->userToken();

        if ($token === null) {
            return $this->storedCharacters();
        }

        return $this->parseCharacters($this->blizzardApiClient->getWithUserToken('profile/user/wow', $token));
    }

    /**
     * @return array<int, string>
     */
    public function getClassIcons(): array
    {
        /** @var array<int, string> $icons */
        $icons = Cache::remember('wow_class_icons', 86400 * 30, function (): array {
            $classIds = range(1, 13);
            $token = $this->blizzardApiClient->getAccessToken();
            $baseUrl = sprintf('https://%s.api.blizzard.com', $this->region);
            $namespace = 'static-'.$this->region;

            /** @var array<string, Response> $responses */
            $responses = Http::pool(function (Pool $pool) use ($classIds, $baseUrl, $namespace, $token): void {
                foreach ($classIds as $classId) {
                    $pool->as((string) $classId)
                        ->withToken($token)
                        ->withHeaders(['Battlenet-Namespace' => $namespace])
                        ->get(sprintf('%s/data/wow/media/playable-class/%s', $baseUrl, $classId), [
                            'locale' => 'fr_FR',
                            'namespace' => $namespace,
                        ]);
                }
            });

            $icons = [];
            foreach ($responses as $key => $response) {
                if (! $response->ok()) {
                    continue;
                }

                /** @var list<array{key: string, value: string}> $assets */
                $assets = $response->json('assets') ?? [];
                foreach ($assets as $asset) {
                    if ($asset['key'] === 'icon') {
                        $icons[(int) $key] = $asset['value'];
                        break;
                    }
                }
            }

            return $icons;
        });

        return $icons;
    }

    /**
     * @return list<AccountCharacter>
     */
    private function parseCharacters(ResponsePayload $responsePayload): array
    {
        $characters = [];

        foreach ($responsePayload->objectList('wow_accounts') as $account) {
            foreach ($account->objectList('characters') as $char) {
                $charRealm = $char->optionalObject('realm');
                $charClass = $char->optionalObject('playable_class');
                $charRace = $char->optionalObject('playable_race');

                $characters[] = [
                    'name' => $char->lenientString('name') ?? '',
                    'realm' => $charRealm?->optionalString('name') ?? '',
                    'realmSlug' => $charRealm?->optionalString('slug') ?? '',
                    'level' => $char->optionalInt('level') ?? 0,
                    'classId' => $charClass?->optionalInt('id') ?? 0,
                    'className' => $charClass?->optionalString('name') ?? '',
                    'raceId' => $charRace?->optionalInt('id') ?? 0,
                    'raceName' => $charRace?->optionalString('name') ?? '',
                    'faction' => $char->optionalObject('faction')?->optionalString('name') ?? '',
                    'avatarUrl' => '',
                ];
            }
        }

        return $this->sortedByName($characters);
    }

    /**
     * @return list<AccountCharacter>
     */
    private function storedCharacters(): array
    {
        $accountRoster = $this->currentPlayer->roster();

        if ($accountRoster->isEmpty()) {
            return [];
        }

        $classNames = $this->playableNameService->classNames();
        $raceNames = $this->playableNameService->raceNames();

        return $this->sortedByName(array_map(fn (RosterCharacter $rosterCharacter): array => [
            'name' => $rosterCharacter->name,
            'realm' => $rosterCharacter->realm,
            'realmSlug' => $rosterCharacter->realmSlug,
            'level' => $rosterCharacter->level,
            'classId' => $rosterCharacter->classId,
            'className' => $classNames[$rosterCharacter->classId] ?? '',
            'raceId' => $rosterCharacter->raceId,
            'raceName' => $raceNames[$rosterCharacter->raceId] ?? '',
            'faction' => $this->factionName($rosterCharacter->faction),
            'avatarUrl' => '',
        ], $accountRoster->all()));
    }

    /**
     * Blizzard gives both factions the same name in every language of the site.
     */
    private function factionName(string $faction): string
    {
        return match ($faction) {
            'ALLIANCE' => 'Alliance',
            'HORDE' => 'Horde',
            'NEUTRAL' => __('account.characters.faction_neutral'),
            default => '',
        };
    }

    /**
     * @param  list<AccountCharacter>  $characters
     * @return list<AccountCharacter>
     */
    private function sortedByName(array $characters): array
    {
        usort($characters, fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return $characters;
    }

    /**
     * @param  list<AccountCharacter>  $characters
     * @return list<AccountCharacter>
     */
    private function fetchAvatars(array $characters, string $token): array
    {
        $baseUrl = sprintf('https://%s.api.blizzard.com', $this->region);
        $namespace = 'profile-'.$this->region;

        /** @var array<int, Response> $responses */
        $responses = Http::pool(function (Pool $pool) use ($characters, $baseUrl, $namespace, $token): void {
            foreach ($characters as $i => $char) {
                $realm = mb_strtolower($char['realmSlug']);
                $name = mb_strtolower($char['name']);

                $pool->as((string) $i)
                    ->withToken($token)
                    ->withHeaders(['Battlenet-Namespace' => $namespace])
                    ->get(sprintf('%s/profile/wow/character/%s/%s/character-media', $baseUrl, $realm, $name), [
                        'locale' => 'fr_FR',
                    ]);
            }
        });

        foreach ($characters as $i => &$char) {
            if (! isset($responses[$i])) {
                continue;
            }

            $response = $responses[$i];
            if ($response->ok()) {
                $decoded = $response->json();
                $media = ResponsePayload::forEndpoint('character-media', is_array($decoded) ? $decoded : []);
                foreach ($media->objectList('assets') as $responsePayload) {
                    if ($responsePayload->optionalString('key') === 'avatar') {
                        $char['avatarUrl'] = $responsePayload->optionalString('value') ?? '';
                        break;
                    }
                }
            }
        }

        return $characters;
    }
}
