<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\ValueObjects\ClassifiedType;
use App\Domain\ValueObjects\EvidenceMethod;
use App\Domain\ValueObjects\EvidenceSource;
use App\Domain\ValueObjects\ExpansionChange;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * An element of a report worth reading one by one: moved, invalid, unclassified, or a recipe
 * that arrived outside its tier. The others are only counted.
 *
 * @property int $report_id
 * @property ClassifiedType $type
 * @property int $element_id
 * @property string $name_fr
 * @property int|null $current_expansion
 * @property int $proposed_expansion
 * @property EvidenceSource $source
 * @property ExpansionChange $change
 * @property int|null $blizzard_expansion
 * @property EvidenceMethod|null $blizzard_method
 * @property string|null $blizzard_version
 * @property int|null $tier_id
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static> query()
 */
#[Table(name: 'expansion_report_items')]
#[WithoutIncrementing]
#[WithoutTimestamps]
class ExpansionReportItem extends Model
{
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ClassifiedType::class,
            'source' => EvidenceSource::class,
            'change' => ExpansionChange::class,
            'blizzard_method' => EvidenceMethod::class,
        ];
    }
}
