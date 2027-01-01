<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * What a reclassification would change, computed once and never modified. The fingerprint ties
 * the report to the evidence it was computed from.
 *
 * @property int $id
 * @property string $evidence_fingerprint
 * @property Carbon $created_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static> query()
 */
#[Fillable(['evidence_fingerprint'])]
#[Table(name: 'expansion_reports')]
class ExpansionReport extends Model
{
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    public const null UPDATED_AT = null;

    /**
     * @return HasMany<ExpansionReportCount, $this>
     */
    public function counts(): HasMany
    {
        return $this->hasMany(ExpansionReportCount::class, 'report_id');
    }

    /**
     * @return HasMany<ExpansionReportItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ExpansionReportItem::class, 'report_id');
    }
}
