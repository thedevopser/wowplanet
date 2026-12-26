<?php

declare(strict_types=1);

namespace App\Application\Player;

use App\Models\Player;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Session\Session;

/**
 * The only reader of the authentication keys of the session. A session is identified when
 * it names a player whose row exists: a player removed elsewhere leaves an anonymous
 * session, emptied of its identity.
 */
final class CurrentPlayer
{
    private const string PLAYER_KEY = 'bnet_user_id';

    private const string ADMIN_KEY = 'is_admin';

    /**
     * Written by the code before players existed, and dropped whenever the identity changes
     * so that no session keeps a user token.
     *
     * @var list<string>
     */
    private const array LEGACY_KEYS = ['blizzard_user_token', 'bnet_battletag', 'owned_characters']; // @pest-mutate-ignore

    private ?string $loadedFor = null;

    private ?Player $player = null;

    public function __construct(private readonly Session $session) {}

    public function open(string $bnetUserId, bool $isAdmin): void
    {
        $this->forget();
        $this->session->put(self::PLAYER_KEY, $bnetUserId);

        if ($isAdmin) {
            $this->session->put(self::ADMIN_KEY, true);
        }
    }

    public function forget(): void
    {
        $this->session->forget([self::PLAYER_KEY, self::ADMIN_KEY, ...self::LEGACY_KEYS]);
        $this->loadedFor = null;
        $this->player = null;
    }

    public function id(): ?string
    {
        return $this->player()?->bnet_user_id;
    }

    /**
     * @throws PlayerNotIdentifiedException
     */
    public function requireId(): string
    {
        return $this->id() ?? throw PlayerNotIdentifiedException::inSession();
    }

    public function isIdentified(): bool
    {
        return $this->id() !== null;
    }

    public function player(): ?Player
    {
        $bnetUserId = $this->session->get(self::PLAYER_KEY);

        if (! is_string($bnetUserId) || $bnetUserId === '') {
            return null;
        }

        if ($this->loadedFor !== $bnetUserId) {
            $this->loadedFor = $bnetUserId;
            $this->player = Player::query()->find($bnetUserId);
        }

        if (! $this->player instanceof Player) {
            $this->forget();
        }

        return $this->player;
    }

    public function battleTag(): ?string
    {
        return $this->player()?->battletag;
    }

    public function isAdmin(): bool
    {
        return $this->isIdentified() && $this->session->get(self::ADMIN_KEY) === true;
    }

    public function userToken(): ?string
    {
        $player = $this->player();
        $expiresAt = $player?->blizzard_token_expires_at;

        if (! $expiresAt instanceof CarbonImmutable || ! $expiresAt->isAfter(CarbonImmutable::now())) {
            return null;
        }

        return $player->blizzard_token;
    }

    public function roster(): AccountRoster
    {
        $player = $this->player();

        return $player instanceof Player ? $player->characters : new AccountRoster([]);
    }
}
