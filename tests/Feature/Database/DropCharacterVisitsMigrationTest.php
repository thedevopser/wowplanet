<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

function dropCharacterVisitsMigration(): Migration
{
    return require database_path('migrations/2026_12_27_120000_drop_character_visits_table.php');
}

test('the migrated schema keeps no trace of the sheets opened', function (): void {
    expect(Schema::hasTable('character_visits'))->toBeFalse();
});

test('the removal of the visits can be rolled back, then replayed', function (): void {
    $migration = dropCharacterVisitsMigration();

    $migration->down();

    expect(Schema::getColumnListing('character_visits'))->toEqualCanonicalizing([
        'id', 'realm_slug', 'character_name', 'display_name', 'display_realm', 'class_name', 'level', 'last_visited_at', 'created_at', 'updated_at',
    ]);

    $migration->up();
    expect(Schema::hasTable('character_visits'))->toBeFalse();
});
