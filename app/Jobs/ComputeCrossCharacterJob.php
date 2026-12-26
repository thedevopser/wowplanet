<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Application\DTOs\CrossCharacterProgress;
use App\Application\Services\CrossCharacterService;
use App\Jobs\Contracts\DescribedJob;
use App\Models\CrossCharacterData;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Encrypted in the queue as in `failed_jobs`: the payload names the account. No token
 * travels with it, the application token is taken when the job starts. The public label,
 * copied outside `data`, stays readable by the health page.
 */
class ComputeCrossCharacterJob implements DescribedJob, ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    // @pest-mutate-ignore
    public int $timeout = 600;

    /** Un échec part dans « Jobs échoués » et attend qu'un administrateur le relance. */
    public int $tries = 1;

    /**
     * @param  list<array{name: string, realmSlug: string}>  $characters
     */
    public function __construct(
        public readonly string $jobId,
        public readonly string $bnetUserId,
        public readonly array $characters,
        public readonly string $battleTag,
        public readonly string $locale = 'fr',
    ) {
        $this->queue = 'imports';
    }

    public function handle(CrossCharacterService $crossCharacterService): void
    {
        app()->setLocale($this->locale);
        ini_set('memory_limit', '256M');
        Cache::put($this->cacheKey(), ['status' => 'running'], 3600);

        $crossCharacterProgress = new CrossCharacterProgress;

        $crossCharacterService->fetchAndMergeCharacters($this->characters, $crossCharacterProgress);

        $result = $crossCharacterProgress->buildResult();

        CrossCharacterData::query()->updateOrCreate(['bnet_user_id' => $this->bnetUserId, 'locale' => $this->locale], [
            'data' => $result,
            'character_count' => count($this->characters),
            'fetched_at' => now(),
        ]);

        Cache::put($this->cacheKey(), ['status' => 'completed'], 3600);
    }

    /**
     * Appelé par le worker pour une exception comme pour un dépassement de `timeout` : le
     * hub ne reste jamais sur « running ».
     */
    public function failed(\Throwable $throwable): void
    {
        Log::error('Cross-character job failed', [
            'jobId' => $this->jobId,
            'error' => $throwable->getMessage(),
        ]);

        Cache::put($this->cacheKey(), ['status' => 'failed'], 3600);
    }

    public function label(): string
    {
        return 'Données des autres personnages';
    }

    public function account(): string
    {
        return $this->battleTag;
    }

    private function cacheKey(): string
    {
        return 'cross_character:'.$this->jobId;
    }
}
