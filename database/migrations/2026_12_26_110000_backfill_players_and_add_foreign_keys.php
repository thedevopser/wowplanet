<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Raw SQL on purpose: the models will change, this migration must not. Locking the three
 * tables keeps the previous code from writing an account row between the backfill and
 * its foreign key, which would make the constraint fail in production.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const array ACCOUNT_TABLES = ['cross_character_data', 'character_tasks', 'character_favorites'];

    public function up(): void
    {
        DB::transaction(function (): void {
            DB::statement('LOCK TABLE cross_character_data, character_tasks, character_favorites IN SHARE ROW EXCLUSIVE MODE');
            array_map($this->deleteRowsWithoutAccount(...), self::ACCOUNT_TABLES);
            $this->createPlayers();
            array_map($this->addForeignKey(...), self::ACCOUNT_TABLES);
        });
    }

    public function down(): void
    {
        array_map($this->dropForeignKey(...), self::ACCOUNT_TABLES);
    }

    private function deleteRowsWithoutAccount(string $table): void
    {
        DB::table($table)->where('bnet_user_id', '')->delete();
    }

    private function createPlayers(): void
    {
        DB::statement(<<<'SQL'
            INSERT INTO players (bnet_user_id, first_seen_at, last_seen_at)
            SELECT bnet_user_id, COALESCE(MIN(seen_at), ?), COALESCE(MAX(seen_at), ?)
            FROM (
                SELECT bnet_user_id, fetched_at AS seen_at FROM cross_character_data
                UNION ALL SELECT bnet_user_id, created_at FROM character_tasks
                UNION ALL SELECT bnet_user_id, updated_at FROM character_tasks
                UNION ALL SELECT bnet_user_id, created_at FROM character_favorites
                UNION ALL SELECT bnet_user_id, updated_at FROM character_favorites
            ) AS traces
            GROUP BY bnet_user_id
            ON CONFLICT (bnet_user_id) DO NOTHING
            SQL, [now(), now()]);
    }

    private function addForeignKey(string $table): void
    {
        DB::statement(sprintf(
            'ALTER TABLE %1$s ADD CONSTRAINT %1$s_bnet_user_id_foreign FOREIGN KEY (bnet_user_id) REFERENCES players (bnet_user_id) ON DELETE CASCADE',
            $table,
        ));
    }

    private function dropForeignKey(string $table): void
    {
        DB::statement(sprintf('ALTER TABLE %1$s DROP CONSTRAINT IF EXISTS %1$s_bnet_user_id_foreign', $table));
    }
};
