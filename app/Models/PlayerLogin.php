<?php

declare(strict_types=1);

namespace App\Models;

use App\Application\Player\LoginOrigin;
use App\Application\Player\LoginTrigger;
use App\Application\Seo\ListingCollection;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One successful pass through Battle.net, with where its link was placed.
 *
 * @property int $id
 * @property string $bnet_user_id
 * @property CarbonImmutable $logged_in_at
 * @property LoginOrigin $origin
 * @property ListingCollection|null $database_list
 * @property LoginTrigger $trigger
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static> query()
 */
#[Fillable(['bnet_user_id', 'logged_in_at', 'origin', 'database_list', 'trigger'])]
#[Table(name: 'player_logins')]
#[WithoutTimestamps]
class PlayerLogin extends Model
{
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'logged_in_at' => 'immutable_datetime',
            'origin' => LoginOrigin::class,
            'database_list' => ListingCollection::class,
            'trigger' => LoginTrigger::class,
        ];
    }
}
