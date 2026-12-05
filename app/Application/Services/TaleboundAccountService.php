<?php

declare(strict_types=1);

namespace App\Application\Services;

use App\Application\Services\Progress\TaleboundProgressAggregator;
use App\Http\Localization\AppLocale;
use App\Infrastructure\Blizzard\BlizzardApiClient;
use App\Infrastructure\Blizzard\Responses\Exceptions\BlizzardContractException;
use App\Infrastructure\Blizzard\Responses\Profile\CharacterAchievementsResponse;
use App\Infrastructure\Blizzard\Responses\Profile\CharacterMountsResponse;
use App\Infrastructure\Blizzard\Responses\Profile\CharacterPetsResponse;
use App\Infrastructure\Blizzard\Responses\Profile\CharacterTitlesResponse;
use App\Infrastructure\Blizzard\Responses\Profile\CharacterToysResponse;
use App\Infrastructure\Blizzard\Responses\ResponsePayload;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Session;

/**
 * Where the account stands in the Talebound game mode. Everything the mode rewards is shared
 * by the account: the collections come from the account endpoints, read with the session
 * token; the achievements, account-wide, and the titles they give are read on the highest
 * level character, which stands for all the others.
 *
 * Five calls, kept fifteen minutes per account and per language, the names following the page.
 * A call that fails leaves what it reads unavailable, never the whole view.
 *
 * @phpstan-import-type TaleboundBlock from TaleboundProgressAggregator
 *
 * @phpstan-type AccountTalebound array{talebound: TaleboundBlock, character: array{name: string, realm: string}|null, updatedAt: string}
 * @phpstan-type AccountTaleboundStatus array{status: 'unauthenticated'}|array{status: 'ready', data: AccountTalebound}
 */
class TaleboundAccountService
{
    private const string RESULT_KEY = 'talebound_account:%s:%s'; // @pest-mutate-ignore

    private const int FRESH_FOR_S = 900; // @pest-mutate-ignore

    private const string ACCOUNT_COLLECTION = 'profile/user/wow/collections/%s';

    private const string CHARACTER = 'profile/wow/character/%s/%s/%s';

    public function __construct(
        private readonly UserCharacterService $userCharacterService,
        private readonly BlizzardApiClient $blizzardApiClient,
        private readonly TaleboundProgressAggregator $taleboundProgressAggregator,
        private readonly Cache $cache,
    ) {}

    /**
     * @return AccountTaleboundStatus
     */
    public function get(): array
    {
        $bnetUserId = $this->bnetUserId();

        if (! $this->userCharacterService->isAuthenticated() || $bnetUserId === '') {
            return ['status' => 'unauthenticated'];
        }

        /** @var AccountTalebound $data */
        $data = $this->cache->remember($this->resultKey($bnetUserId), self::FRESH_FOR_S, $this->compute(...));

        return ['status' => 'ready', 'data' => $data];
    }

    public function refresh(): void
    {
        foreach (AppLocale::cases() as $appLocale) {
            $this->cache->forget(sprintf(self::RESULT_KEY, $this->bnetUserId(), $appLocale->value));
        }
    }

    /**
     * @return AccountTalebound
     */
    private function compute(): array
    {
        $character = $this->highestLevelCharacter();
        $achievements = $this->characterPayload($character, 'achievements');
        $titles = $this->characterPayload($character, 'titles');

        return [
            'talebound' => $this->taleboundProgressAggregator->aggregate(
                $this->mapped($this->accountCollection('mounts'), static fn (ResponsePayload $responsePayload): array => CharacterMountsResponse::fromPayload($responsePayload)->mountIds),
                $this->mapped($this->accountCollection('pets'), static fn (ResponsePayload $responsePayload): array => CharacterPetsResponse::fromPayload($responsePayload)->speciesIds),
                $this->mapped($this->accountCollection('toys'), static fn (ResponsePayload $responsePayload): ?array => CharacterToysResponse::fromPayload($responsePayload)->toyIds),
                $this->mapped($titles, static fn (ResponsePayload $responsePayload): ?array => CharacterTitlesResponse::fromPayload($responsePayload)->titleIds),
                $this->mapped($achievements, static fn (ResponsePayload $responsePayload): array => CharacterAchievementsResponse::fromPayload($responsePayload)->completedAchievementIds),
            ),
            'character' => $character === null ? null : ['name' => $character['name'], 'realm' => $character['realm']],
            'updatedAt' => now()->toIso8601String(),
        ];
    }

    /**
     * @return array{name: string, realm: string, realmSlug: string}|null
     */
    private function highestLevelCharacter(): ?array
    {
        try {
            $characters = $this->userCharacterService->getUserCharactersWithoutAvatars();
        } catch (GuzzleException|BlizzardContractException) {
            return null;
        }

        $highest = null;
        foreach ($characters as $character) {
            if ($highest === null || $character['level'] > $highest['level']) {
                $highest = $character;
            }
        }

        return $highest === null ? null : ['name' => $highest['name'], 'realm' => $highest['realm'], 'realmSlug' => $highest['realmSlug']];
    }

    private function accountCollection(string $collection): ?ResponsePayload
    {
        /** @var string $token */
        $token = Session::get('blizzard_user_token', '');

        return $this->payload(fn (): ResponsePayload => $this->blizzardApiClient->getWithUserToken(sprintf(self::ACCOUNT_COLLECTION, $collection), $token));
    }

    /**
     * @param  array{name: string, realm: string, realmSlug: string}|null  $character
     */
    private function characterPayload(?array $character, string $path): ?ResponsePayload
    {
        if ($character === null) {
            return null;
        }

        $endpoint = sprintf(self::CHARACTER, mb_strtolower($character['realmSlug']), mb_strtolower($character['name']), $path);

        return $this->payload(fn (): ResponsePayload => $this->blizzardApiClient->getResponse($endpoint));
    }

    /**
     * @param  callable(): ResponsePayload  $call
     */
    private function payload(callable $call): ?ResponsePayload
    {
        try {
            return $call();
        } catch (GuzzleException|BlizzardContractException) {
            return null;
        }
    }

    /**
     * @param  callable(ResponsePayload): (list<int>|null)  $map
     * @return list<int>|null
     */
    private function mapped(?ResponsePayload $responsePayload, callable $map): ?array
    {
        return $responsePayload instanceof ResponsePayload ? $map($responsePayload) : null;
    }

    private function resultKey(string $bnetUserId): string
    {
        return sprintf(self::RESULT_KEY, $bnetUserId, AppLocale::current()->value);
    }

    private function bnetUserId(): string
    {
        /** @var string $bnetUserId */
        $bnetUserId = Session::get('bnet_user_id', '');

        return $bnetUserId;
    }
}
