<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\ValueObjects\TaleboundRewardKind;
use Database\Factories\WowTaleboundRewardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A reward of the Talebound game mode. Its key is the pair (kind, blizzard_id): Eloquent
 * cannot address such a row by key, so the import writes by `upsert` and deletes by query.
 *
 * @property TaleboundRewardKind $kind
 * @property int $blizzard_id
 * @property int|null $item_id
 * @property string $name_fr
 * @property string|null $name_en
 * @property string|null $icon_url
 * @property int|null $achievement_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static> query()
 */
#[Fillable([
    'kind',
    'blizzard_id',
    'item_id',
    'name_fr',
    'name_en',
    'icon_url',
    'achievement_id',
])]
#[Table(name: 'wow_talebound_rewards', key: 'blizzard_id')]
#[WithoutIncrementing]
class WowTaleboundReward extends Model
{
    /** @use HasFactory<WowTaleboundRewardFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'kind' => TaleboundRewardKind::class,
        ];
    }
}
