<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion;

use Illuminate\Database\Schema\Blueprint;

/**
 * The six columns that justify the expansion of an element, spelled alike on every table that
 * holds them. They stay empty until the rule classifies the element.
 */
final class OriginColumns
{
    /**
     * The PostgreSQL type of each column.
     *
     * @var array<string, string>
     */
    public const array TYPES = [
        'origin_source' => 'text',
        'origin_method' => 'text',
        'origin_version' => 'text',
        'origin_patch' => 'integer',
        'origin_tier_id' => 'integer',
        'origin_arrival' => 'smallint',
    ];

    public static function addTo(Blueprint $blueprint): void
    {
        $blueprint->string('origin_source', 16)->nullable();
        $blueprint->string('origin_method', 16)->nullable();
        $blueprint->string('origin_version', 32)->nullable();
        $blueprint->integer('origin_patch')->nullable();
        $blueprint->integer('origin_tier_id')->nullable();
        $blueprint->smallInteger('origin_arrival')->nullable();
    }
}
