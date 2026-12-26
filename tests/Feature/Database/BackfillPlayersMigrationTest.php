<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

function backfillPlayersMigration(): Migration
{
    return require database_path('migrations/2026_12_26_110000_backfill_players_and_add_foreign_keys.php');
}

/**
 * The state the migration meets in production: the three account tables written by
 * the code before players existed, with no foreign key and no player.
 */
function seedPreviousAccountTables(): void
{
    backfillPlayersMigration()->down();

    DB::table('character_tasks')->insert([
        ['bnet_user_id' => '101', 'realm_slug' => 'hyjal', 'character_name' => 'thrall', 'name' => 'Raid', 'reset_type' => 'weekly', 'created_at' => '2026-04-02 10:00:00', 'updated_at' => '2026-06-01 08:00:00'],
        ['bnet_user_id' => '', 'realm_slug' => 'hyjal', 'character_name' => 'nobody', 'name' => 'Orphan', 'reset_type' => 'daily', 'created_at' => '2026-04-02 10:00:00', 'updated_at' => '2026-04-02 10:00:00'],
    ]);
    DB::table('character_favorites')->insert([
        ['bnet_user_id' => '101', 'realm_slug' => 'hyjal', 'character_name' => 'thrall', 'created_at' => '2026-03-20 09:00:00', 'updated_at' => '2026-03-20 09:00:00'],
        ['bnet_user_id' => '202', 'realm_slug' => 'dalaran', 'character_name' => 'jaina', 'created_at' => '2026-05-05 12:00:00', 'updated_at' => '2026-05-06 12:00:00'],
    ]);
    DB::table('cross_character_data')->insert([
        ['bnet_user_id' => '303', 'locale' => 'fr', 'data' => '{}', 'character_count' => 2, 'fetched_at' => '2026-12-01 18:00:00'],
        ['bnet_user_id' => '303', 'locale' => 'en', 'data' => '{}', 'character_count' => 2, 'fetched_at' => '2026-12-02 18:00:00'],
        ['bnet_user_id' => '404', 'locale' => 'fr', 'data' => '{}', 'character_count' => 0, 'fetched_at' => null],
        ['bnet_user_id' => '', 'locale' => 'fr', 'data' => '{}', 'character_count' => 0, 'fetched_at' => null],
    ]);
}

test('the backfill gives a player to every account found in the account tables', function (): void {
    seedPreviousAccountTables();

    backfillPlayersMigration()->up();

    expect(DB::table('players')->orderBy('bnet_user_id')->pluck('bnet_user_id')->all())->toBe(['101', '202', '303', '404'])
        ->and(DB::table('players')->whereNotNull('battletag')->count())->toBe(0);
});

test('the backfill dates a player from the oldest and the newest trace it left', function (): void {
    seedPreviousAccountTables();

    backfillPlayersMigration()->up();

    $first = DB::table('players')->where('bnet_user_id', '101')->first();
    $cross = DB::table('players')->where('bnet_user_id', '303')->first();

    expect(Date::parse($first->first_seen_at)->toDateTimeString())->toBe('2026-03-20 09:00:00')
        ->and(Date::parse($first->last_seen_at)->toDateTimeString())->toBe('2026-06-01 08:00:00')
        ->and(Date::parse($cross->first_seen_at)->toDateTimeString())->toBe('2026-12-01 18:00:00')
        ->and(Date::parse($cross->last_seen_at)->toDateTimeString())->toBe('2026-12-02 18:00:00');
});

test('the backfill dates a player without any known date at the time of the migration', function (): void {
    seedPreviousAccountTables();
    $this->travelTo(Date::parse('2026-12-27 03:00:00'));

    backfillPlayersMigration()->up();

    $undated = DB::table('players')->where('bnet_user_id', '404')->first();

    expect(Date::parse($undated->first_seen_at)->toDateTimeString())->toBe('2026-12-27 03:00:00')
        ->and(Date::parse($undated->last_seen_at)->toDateTimeString())->toBe('2026-12-27 03:00:00');
});

test('the backfill removes the rows that belong to no account and keeps every other row', function (): void {
    seedPreviousAccountTables();

    backfillPlayersMigration()->up();

    expect(DB::table('character_tasks')->pluck('character_name')->all())->toBe(['thrall'])
        ->and(DB::table('character_favorites')->count())->toBe(2)
        ->and(DB::table('cross_character_data')->count())->toBe(3);
});

test('a player removed after the backfill takes its account rows with it', function (): void {
    seedPreviousAccountTables();

    backfillPlayersMigration()->up();
    DB::table('players')->where('bnet_user_id', '101')->delete();

    expect(DB::table('character_tasks')->where('bnet_user_id', '101')->count())->toBe(0)
        ->and(DB::table('character_favorites')->where('bnet_user_id', '101')->count())->toBe(0)
        ->and(DB::table('character_favorites')->where('bnet_user_id', '202')->count())->toBe(1);
});

test('a failing backfill leaves the account tables and players as they were', function (): void {
    seedPreviousAccountTables();
    DB::unprepared(<<<'SQL'
        CREATE FUNCTION refuse_player() RETURNS trigger AS $$ BEGIN RAISE EXCEPTION 'refused'; END; $$ LANGUAGE plpgsql;
        CREATE TRIGGER refuse_player BEFORE INSERT ON players FOR EACH ROW EXECUTE FUNCTION refuse_player();
        SQL);

    expect(fn () => backfillPlayersMigration()->up())->toThrow(Exception::class);

    expect(DB::table('players')->count())->toBe(0)
        ->and(DB::table('character_tasks')->where('bnet_user_id', '')->count())->toBe(1)
        ->and(DB::table('cross_character_data')->where('bnet_user_id', '')->count())->toBe(1);
});
