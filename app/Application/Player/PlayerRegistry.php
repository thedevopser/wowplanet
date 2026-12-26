<?php

declare(strict_types=1);

namespace App\Application\Player;

use App\Infrastructure\Blizzard\Responses\Exceptions\BlizzardContractException;
use App\Models\Player;
use App\Models\PlayerLogin;
use Carbon\CarbonImmutable;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Log;
use JsonException;

/**
 * Writes what a successful pass through Battle.net teaches about a player. It is the only
 * place where a player is created.
 */
final readonly class PlayerRegistry
{
    public function __construct(
        private AccountRosterReader $accountRosterReader,
        private ConnectionInterface $connection,
    ) {}

    public function recordLogin(BattleNetLogin $battleNetLogin, PendingLogin $pendingLogin): void
    {
        $now = CarbonImmutable::now();
        $player = $this->playerOf($battleNetLogin->bnetUserId, $now);

        $player->fill([
            'battletag' => $battleNetLogin->battleTag,
            'blizzard_token' => $battleNetLogin->userToken,
            'blizzard_token_expires_at' => $battleNetLogin->tokenExpiresAt,
            'last_seen_at' => $now,
        ]);
        $this->refreshRoster($player, $battleNetLogin, $now);

        $this->connection->transaction(static function () use ($player, $pendingLogin, $now): void {
            $player->save();

            PlayerLogin::query()->create([
                'bnet_user_id' => $player->bnet_user_id,
                'logged_in_at' => $now,
                'origin' => $pendingLogin->origin,
                'database_list' => $pendingLogin->databaseList,
                'trigger' => $pendingLogin->trigger,
            ]);
        });
    }

    private function playerOf(string $bnetUserId, CarbonImmutable $now): Player
    {
        return Player::query()->find($bnetUserId) ?? new Player([
            'bnet_user_id' => $bnetUserId,
            'characters' => new AccountRoster([]),
            'first_seen_at' => $now,
        ]);
    }

    /**
     * Read before the transaction, which holds no network call. An unreadable list keeps the
     * stored one and its date: the login itself still succeeds.
     */
    private function refreshRoster(Player $player, BattleNetLogin $battleNetLogin, CarbonImmutable $now): void
    {
        try {
            $player->fill([
                'characters' => $this->accountRosterReader->read($battleNetLogin->userToken),
                'characters_synced_at' => $now,
            ]);
        } catch (GuzzleException|BlizzardContractException|JsonException $exception) {
            Log::warning('Account characters unreadable at login', [
                'sub' => $battleNetLogin->bnetUserId,
                'error' => $exception::class,
            ]);
        }
    }
}
