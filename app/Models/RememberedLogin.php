<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\RememberedLoginFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A device that brings its player back without Battle.net until its fixed expiry. The
 * validator itself lives in the cookie of the device and nowhere else.
 *
 * @property int $id
 * @property string $selector
 * @property string $validator_hash
 * @property string $bnet_user_id
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable $created_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static> query()
 */
#[Fillable(['selector', 'validator_hash', 'bnet_user_id', 'expires_at', 'last_used_at', 'created_at'])]
#[Hidden(['validator_hash'])]
#[Table(name: 'remembered_logins')]
#[WithoutTimestamps]
class RememberedLogin extends Model
{
    /** @use HasFactory<RememberedLoginFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'last_used_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
