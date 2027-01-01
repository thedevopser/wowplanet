<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\ValueObjects\ClassifiedType;
use App\Domain\ValueObjects\EvidenceSource;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * How many elements of a report share the same type, expansions and source: every total of the
 * page is a sum of these lines.
 *
 * @property int $report_id
 * @property ClassifiedType $type
 * @property int|null $current_expansion
 * @property int $proposed_expansion
 * @property EvidenceSource $source
 * @property int $elements
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static> query()
 */
#[Table(name: 'expansion_report_counts')]
#[WithoutIncrementing]
#[WithoutTimestamps]
class ExpansionReportCount extends Model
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
        ];
    }
}
