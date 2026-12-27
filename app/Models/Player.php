<?php

declare(strict_types=1);

namespace App\Models;

use App\Application\Player\AccountRoster;
use App\Models\Casts\AccountRosterCast;
use Carbon\CarbonImmutable;
use Database\Factories\PlayerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A Battle.net account known to the site. The user token is kept here, encrypted, and
 * nowhere else.
 *
 * @property string $bnet_user_id
 * @property string|null $battletag
 * @property string|null $blizzard_token
 * @property CarbonImmutable|null $blizzard_token_expires_at
 * @property AccountRoster $characters
 * @property CarbonImmutable|null $characters_synced_at
 * @property CarbonImmutable $first_seen_at
 * @property CarbonImmutable $last_seen_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static> query()
 */
#[Fillable([
    'bnet_user_id',
    'battletag',
    'blizzard_token',
    'blizzard_token_expires_at',
    'characters',
    'characters_synced_at',
    'first_seen_at',
    'last_seen_at',
])]
#[Hidden(['blizzard_token'])]
#[Table(name: 'players', key: 'bnet_user_id', keyType: 'string')]
#[WithoutIncrementing]
#[WithoutTimestamps]
class Player extends Model
{
    /** @use HasFactory<PlayerFactory> */
    use HasFactory;

    /**
     * @phpstan-impure the player may be deleted between two calls
     */
    public static function isKnown(string $bnetUserId): bool
    {
        return self::query()->whereKey($bnetUserId)->exists();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'blizzard_token' => 'encrypted',
            'blizzard_token_expires_at' => 'immutable_datetime',
            'characters' => AccountRosterCast::class,
            'characters_synced_at' => 'immutable_datetime',
            'first_seen_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
        ];
    }
}
