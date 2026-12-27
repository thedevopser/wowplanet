<?php

declare(strict_types=1);

namespace App\Application\Services;

use App\Application\DTOs\AccountScoreProgress;
use App\Application\Player\CurrentPlayer;
use App\Application\Player\PlayerCacheKeys;
use App\Domain\Services\ScoreCalculator;
use App\Domain\ValueObjects\ScoreInput;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * @phpstan-import-type AccountScoreResult from AccountScoreProgress
 */
class AccountScoreService
{
    // @pest-mutate-ignore
    private const int BATCH_SIZE = 1;

    // @pest-mutate-ignore
    private const int CACHE_TTL = 86400;

    // @pest-mutate-ignore
    private const int PROGRESS_TTL = 3600;

    /** Forme du résultat en cache : à faire monter quand une clé s'y ajoute, pour ne jamais relire un ancien résultat incomplet. */
    public const string RESULT_SHAPE = 'r2'; // @pest-mutate-ignore

    public function __construct(
        private readonly CharacterProfileService $characterProfileService,
        private readonly UserCharacterService $userCharacterService,
        private readonly ScoreCalculator $scoreCalculator,
        private readonly CurrentPlayer $currentPlayer,
    ) {}

    /**
     * @return array{status: 'unauthenticated'}|array{status: 'ready', data: AccountScoreResult|null}|array{status: 'computing', progress: array{loaded: int, errors: int, total: int, current: string}}
     */
    public function getOrCompute(): array
    {
        $bnetUserId = $this->currentPlayer->id();

        if ($bnetUserId === null) {
            return ['status' => 'unauthenticated'];
        }

        $cacheKey = PlayerCacheKeys::accountScore($bnetUserId);

        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            /** @var AccountScoreResult $cached written only by finalize(), below */
            return ['status' => 'ready', 'data' => $cached];
        }

        $progressKey = PlayerCacheKeys::accountScoreProgress($bnetUserId);
        $progress = Cache::get($progressKey);

        if (! $progress instanceof AccountScoreProgress) {
            $characters = $this->userCharacterService->getUserCharacters();
            if ($characters === []) {
                return ['status' => 'ready', 'data' => null];
            }

            $charList = array_map(static fn (array $c): array => [
                'realmSlug' => $c['realmSlug'],
                'name' => $c['name'],
            ], $characters);

            $progress = new AccountScoreProgress($charList);
        }

        $total = count($progress->characters);
        $current = $progress->processed + count($progress->errors);

        if ($current >= $total) {
            return $this->finalize($progress, $cacheKey, $progressKey);
        }

        /** @var list<array{realmSlug: string, name: string}> $batch */
        $batch = array_slice($progress->characters, $current, self::BATCH_SIZE);

        foreach ($batch as $char) {
            try {
                $profile = $this->characterProfileService->getProfile(
                    $char['realmSlug'],
                    mb_strtolower($char['name']),
                );
                $progress->mergeProfile($profile);
            } catch (\Exception $exception) {
                Log::warning('Account score: failed to load character', [
                    'character' => $char['name'],
                    'realm' => $char['realmSlug'],
                    'error' => $exception->getMessage(),
                ]);
                $progress->errors[] = $char['name'];
            }
        }

        $current = $progress->processed + count($progress->errors);

        if ($current >= $total) {
            return $this->finalize($progress, $cacheKey, $progressKey);
        }

        Cache::put($progressKey, $progress, self::PROGRESS_TTL);

        $nextChar = $progress->characters[$current] ?? null;

        return [
            'status' => 'computing',
            'progress' => [
                'loaded' => $progress->processed,
                'errors' => count($progress->errors),
                'total' => $total,
                'current' => $nextChar['name'] ?? '',
            ],
        ];
    }

    public function invalidate(): void
    {
        $bnetUserId = $this->currentPlayer->id();

        if ($bnetUserId === null) {
            return;
        }

        Cache::forget(PlayerCacheKeys::accountScore($bnetUserId));
        Cache::forget(PlayerCacheKeys::accountScoreProgress($bnetUserId));
    }

    /**
     * @return array{status: 'ready', data: AccountScoreResult}
     */
    private function finalize(AccountScoreProgress $accountScoreProgress, string $cacheKey, string $progressKey): array
    {
        $result = $accountScoreProgress->buildResult();
        $result['score'] = $this->scoreCalculator->compute($this->toScoreInput($result));

        Cache::put($cacheKey, $result, self::CACHE_TTL);
        Cache::forget($progressKey);

        return ['status' => 'ready', 'data' => $result];
    }

    /**
     * @param  AccountScoreResult  $result
     */
    private function toScoreInput(array $result): ScoreInput
    {
        return new ScoreInput(
            collections: $result['collections'],
            mounts: $result['mounts'],
            pets: $result['pets'],
            decor: $result['decor'],
            professions: $result['professions'],
            appearances: $result['appearances'],
            raids: $result['raids'],
            bestProfessionStats: $result['bestProfessionStats'],
        );
    }
}
