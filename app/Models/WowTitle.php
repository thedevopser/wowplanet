<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\WowTitleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A title of the game and the achievements that give it, as the title detail of the API
 * says. The names follow the title index at every import; the achievements are read once.
 *
 * @property int $id
 * @property string $name_fr
 * @property string|null $name_en
 * @property list<int> $achievement_ids
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static> query()
 */
#[Fillable([
    'id',
    'name_fr',
    'name_en',
    'achievement_ids',
])]
#[Table(name: 'wow_titles', key: 'id')]
#[WithoutIncrementing]
class WowTitle extends Model
{
    /** @use HasFactory<WowTitleFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'achievement_ids' => 'array',
        ];
    }
}
