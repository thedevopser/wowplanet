<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A reclassification applied to the catalogue, with the report and the evidence that allowed it
 * and the number of elements it wrote. The state from before is in `expansion_restore_points`.
 *
 * @property int $id
 * @property int|null $report_id
 * @property string $evidence_fingerprint
 * @property int $elements
 * @property Carbon $created_at
 * @property Carbon|null $undone_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static> query()
 */
#[Fillable(['report_id', 'evidence_fingerprint', 'elements'])]
#[Table(name: 'expansion_reclassifications')]
class ExpansionReclassification extends Model
{
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    public const null UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['undone_at' => 'datetime'];
    }
}
