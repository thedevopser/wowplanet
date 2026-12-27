<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

test('every bnet_user_id column outside players cascades from players', function (): void {
    $columns = DB::select(<<<'SQL'
        SELECT c.table_name, rc.delete_rule, ccu.table_name AS referenced_table, ccu.column_name AS referenced_column
        FROM information_schema.columns c
        LEFT JOIN information_schema.key_column_usage kcu
            ON kcu.table_schema = c.table_schema AND kcu.table_name = c.table_name AND kcu.column_name = c.column_name
        LEFT JOIN information_schema.referential_constraints rc
            ON rc.constraint_schema = kcu.constraint_schema AND rc.constraint_name = kcu.constraint_name
        LEFT JOIN information_schema.constraint_column_usage ccu
            ON ccu.constraint_schema = rc.unique_constraint_schema AND ccu.constraint_name = rc.unique_constraint_name
        WHERE c.table_schema = current_schema()
            AND c.column_name = 'bnet_user_id'
            AND c.table_name <> 'players'
        SQL);

    $tables = array_values(array_unique(array_map(static fn (object $column): string => $column->table_name, $columns)));
    $cascading = array_values(array_unique(array_map(
        static fn (object $column): string => $column->table_name,
        array_filter($columns, static fn (object $column): bool => $column->delete_rule === 'CASCADE'
            && $column->referenced_table === 'players'
            && $column->referenced_column === 'bnet_user_id'),
    )));

    sort($tables);
    sort($cascading);

    expect($tables)->toContain('character_tasks', 'character_favorites', 'cross_character_data', 'player_logins', 'remembered_logins')
        ->and($cascading)->toBe($tables);
});
