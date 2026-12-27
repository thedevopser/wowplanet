<?php

declare(strict_types=1);

namespace App\Application\Player;

use App\Models\RememberedLogin;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * The devices that bring a player back without Battle.net. The expiry is fixed when the
 * player passes through Battle.net and never slides with the visits.
 */
final readonly class RememberedLoginRegistry
{
    public const int LIFETIME_DAYS = 30; // @pest-mutate-ignore

    public function __construct(private ConnectionInterface $connection) {}

    /**
     * No scheduled task runs in production: the expired logins of the player leave here.
     */
    public function remember(string $bnetUserId, ?RememberedCredential $replaced): RememberedCredential
    {
        $now = CarbonImmutable::now();
        $issued = RememberedCredential::generate();

        $this->connection->transaction(function () use ($bnetUserId, $replaced, $issued, $now): void {
            RememberedLogin::query()->where('bnet_user_id', $bnetUserId)->where('expires_at', '<=', $now)->delete();

            if ($replaced instanceof RememberedCredential) {
                $this->forget($replaced);
            }

            RememberedLogin::query()->create([
                'selector' => $issued->selector,
                'validator_hash' => $issued->validatorHash(),
                'bnet_user_id' => $bnetUserId,
                'expires_at' => $now->addDays(self::LIFETIME_DAYS),
                'created_at' => $now,
            ]);
        });

        return $issued;
    }

    /**
     * A known selector with a wrong validator is a stolen or replayed cookie: its login is
     * removed, so that the device goes through Battle.net again.
     */
    public function restore(RememberedCredential $rememberedCredential): ?string
    {
        $login = $this->loginOf($rememberedCredential);

        if (! $login instanceof RememberedLogin) {
            return null;
        }

        if (! $rememberedCredential->matches($login->validator_hash)) {
            $login->delete();

            return null;
        }

        if ($this->isExpired($login)) {
            return null;
        }

        $login->update(['last_used_at' => CarbonImmutable::now()]);

        return $login->bnet_user_id;
    }

    public function ownerOf(RememberedCredential $rememberedCredential): ?string
    {
        $login = $this->loginOf($rememberedCredential);

        if (! $login instanceof RememberedLogin || ! $rememberedCredential->matches($login->validator_hash) || $this->isExpired($login)) {
            return null;
        }

        return $login->bnet_user_id;
    }

    public function forget(RememberedCredential $rememberedCredential): void
    {
        RememberedLogin::query()->where('selector', $rememberedCredential->selector)->delete();
    }

    private function loginOf(RememberedCredential $rememberedCredential): ?RememberedLogin
    {
        return RememberedLogin::query()->where('selector', $rememberedCredential->selector)->first();
    }

    private function isExpired(RememberedLogin $rememberedLogin): bool
    {
        return ! $rememberedLogin->expires_at->isAfter(CarbonImmutable::now());
    }
}
