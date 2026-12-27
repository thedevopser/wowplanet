<?php

declare(strict_types=1);

namespace App\Application\Player;

use App\Models\Player;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Erases what the site keeps about a player. Every table that names a player cascades from
 * `players`; only the failed jobs and the cache need to be reached apart.
 */
final readonly class PlayerDataEraser
{
    /**
     * The text is looked for before the payload is read as JSON: another job may carry a
     * payload that PostgreSQL refuses to convert, and it must not block a deletion.
     */
    private const string OWNED_PAYLOAD = <<<'SQL'
        CASE WHEN strpos(payload, ?) > 0 THEN payload::jsonb #>> '{described,owner}' = ? ELSE false END
        SQL;

    public function __construct(
        private ConnectionInterface $connection,
        private Repository $cache,
    ) {}

    public function erase(string $bnetUserId): void
    {
        $this->connection->transaction(function () use ($bnetUserId): void {
            $this->connection->table('failed_jobs')
                ->whereRaw(self::OWNED_PAYLOAD, [sprintf('"owner":"%s"', $bnetUserId), $bnetUserId])
                ->delete();

            Player::query()->whereKey($bnetUserId)->delete();
        });

        $this->eraseCache($bnetUserId);
    }

    /**
     * The deletion is already final here: keys that resist expire within a day.
     */
    private function eraseCache(string $bnetUserId): void
    {
        try {
            $this->cache->deleteMultiple(PlayerCacheKeys::for($bnetUserId));
        } catch (Throwable $throwable) {
            Log::error('Player cache not erased', ['error' => $throwable->getMessage()]);
        }
    }
}
