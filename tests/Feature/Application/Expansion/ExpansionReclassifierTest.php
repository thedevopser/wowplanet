<?php

declare(strict_types=1);

use App\Application\Expansion\ActiveCatalogueChangedException;
use App\Application\Expansion\ExpansionReclassifier;
use App\Application\Expansion\ExpansionReportProducer;
use App\Application\Expansion\ReclassificationRefusal;
use App\Application\Expansion\ReclassificationRefusedException;
use App\Application\Import\CurrentImport;
use App\Models\ExpansionReclassification;
use App\Models\ExpansionReport;
use App\Models\ExpansionReportCount;
use App\Models\WowAchievement;
use App\Models\WowQuest;
use App\Models\WowRecipe;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

const RECLASSIFIED_TABLES = ['wow_quests', 'wow_achievements', 'wow_recipes'];

const DATED_QUESTS = "1,0,client,1.14.4.51829\n25205,3,client,4.4.2.60895\n30000,,undecided,7.3.5.25848\n92715,11,client,12.0.0.65390\n";

const DATED_ACHIEVEMENTS = "7,5,category,12.1.7.71586\n10398,,silent_category,12.1.7.71586\n";

const DATED_RECIPES = "100,9,client,10.0.0.46181\n103,9,client,10.0.0.46181\n";

beforeEach(function (): void {
    $this->evidenceDirectory = useTestExpansionEvidence();
    writeTestEvidence($this->evidenceDirectory, [
        'quest' => DATED_QUESTS,
        'achievement' => DATED_ACHIEVEMENTS,
        'recipe' => DATED_RECIPES,
        'recipe_tier' => "100,2437,0\n101,2822,9\n103,0,\n",
    ], ['quest' => "30000,70003,Zones\n"]);
});

afterEach(function (): void {
    removeDirectory($this->evidenceDirectory);
});

/**
 * Active and inactive elements of the three types, on expansions the evidence contradicts.
 */
function catalogueToReclassify(): void
{
    foreach ([[1, 0], [25205, 0], [30000, 5], [40000, 11], [92715, -3]] as [$id, $expansion]) {
        WowQuest::factory()->create(['id' => $id, 'expansion_id' => $expansion]);
    }

    WowAchievement::factory()->create(['id' => 7, 'expansion_id' => 99]);
    WowAchievement::factory()->create(['id' => 10398, 'expansion_id' => 99]);
    WowRecipe::factory()->create(['id' => 100, 'expansion_id' => 0]);
    WowRecipe::factory()->create(['id' => 101, 'expansion_id' => 0]);
    WowRecipe::factory()->create(['id' => 103, 'expansion_id' => 0]);
}

function inactiveElements(): void
{
    WowQuest::factory()->create(['id' => 2, 'expansion_id' => 7, 'is_active' => false]);
    WowAchievement::factory()->create(['id' => 8, 'expansion_id' => 7, 'is_active' => false]);
    WowRecipe::factory()->create(['id' => 102, 'expansion_id' => 7, 'is_active' => false]);
}

function producedReport(): ExpansionReport
{
    return resolve(ExpansionReportProducer::class)->produce('12345');
}

function reclassify(): ?ExpansionReclassification
{
    return resolve(ExpansionReclassifier::class)->apply('12345');
}

/**
 * The expansion and the origin of every element, by identifier.
 *
 * @return array<int, list<int|string|null>>
 */
function storedExpansions(string $table): array
{
    return DB::table($table)->orderBy('id')->get(['id', 'expansion_id', 'origin_source', 'origin_method', 'origin_version', 'origin_patch', 'origin_tier_id', 'origin_arrival'])
        ->mapWithKeys(fn (stdClass $row): array => [$row->id => array_slice(array_values((array) $row), 1)])
        ->all();
}

/**
 * Everything a refusal or a failure has to leave as it was.
 *
 * @return array<string, string>
 */
function reclassificationSnapshot(): array
{
    $tables = ['wow_quests' => 'id', 'wow_achievements' => 'id', 'wow_recipes' => 'id', 'expansion_reclassifications' => 'id', 'expansion_restore_points' => 'element_id'];

    return array_map(
        fn (string $table, string $key): string => DB::table($table)->orderBy($key)->get()->toJson(),
        array_keys($tables),
        $tables,
    );
}

function refusalOf(Closure $action): ?ReclassificationRefusal
{
    try {
        $action();
    } catch (ReclassificationRefusedException $reclassificationRefusedException) {
        return $reclassificationRefusedException->refusal;
    }

    return null;
}

/**
 * What the site keeps in cache of the pages that count elements by expansion.
 *
 * @return array<string, string>
 */
function cachedDatabasePages(): array
{
    $pages = [
        'database_sidebar_counts' => 'counts',
        'database_sidebar_subcategories:fr' => 'French sections',
        'database_sidebar_subcategories:en' => 'English sections',
        'sitemap_database_xml' => 'sitemap',
    ];
    Cache::putMany($pages);

    return $pages;
}

test('every active element takes the expansion of the rule with what justifies it', function (): void {
    catalogueToReclassify();
    producedReport();

    $reclassification = reclassify();

    expect(storedExpansions('wow_quests'))->toBe([
        1 => [0, 'blizzard', 'client', '1.14.4.51829', null, null, null],
        25205 => [3, 'blizzard', 'client', '4.4.2.60895', null, null, null],
        30000 => [6, 'att', 'oldest_patch', null, 70003, null, null],
        40000 => [99, 'none', null, null, null, null, null],
        92715 => [11, 'blizzard', 'client', '12.0.0.65390', null, null, null],
    ])
        ->and(storedExpansions('wow_achievements'))->toBe([
            7 => [5, 'blizzard', 'category', '12.1.7.71586', null, null, null],
            10398 => [6, 'identifier_order', 'silent_category', '12.1.7.71586', null, null, null],
        ])
        ->and(storedExpansions('wow_recipes'))->toBe([
            100 => [0, 'tier', 'client', '10.0.0.46181', null, 2437, 9],
            101 => [9, 'tier', null, null, null, 2822, null],
            103 => [99, 'none', 'client', '10.0.0.46181', null, 0, 9],
        ])
        ->and($reclassification?->elements)->toBe(10);
});

test('an inactive element stays as it was', function (): void {
    inactiveElements();
    catalogueToReclassify();
    producedReport();
    $before = array_map(fn (string $table): string => DB::table($table)->where('is_active', false)->get()->toJson(), RECLASSIFIED_TABLES);

    expect(reclassify()?->elements)->toBe(10)
        ->and(array_map(fn (string $table): string => DB::table($table)->where('is_active', false)->get()->toJson(), RECLASSIFIED_TABLES))->toBe($before);
});

test('the dates of the imports do not move', function (): void {
    catalogueToReclassify();
    producedReport();
    $dates = fn (): array => array_map(fn (string $table): string => DB::table($table)->orderBy('id')->get(['id', 'created_at', 'updated_at'])->toJson(), RECLASSIFIED_TABLES);
    $before = $dates();
    $this->travel(1)->hours();

    reclassify();

    expect($dates())->toBe($before);
});

test('a report made afterwards finds nothing left to move', function (): void {
    catalogueToReclassify();
    producedReport();
    reclassify();

    $changes = ExpansionReportCount::query()
        ->where('report_id', producedReport()->id)
        ->whereColumn('current_expansion', 'is distinct from', 'proposed_expansion')
        ->count();

    expect($changes)->toBe(0);
});

test('the reclassification remembers the report and the evidence that allowed it', function (): void {
    catalogueToReclassify();
    producedReport();
    $report = producedReport();
    $this->travelTo('2027-01-02 10:12:00');

    expect(reclassify()?->refresh()->only(['report_id', 'evidence_fingerprint', 'elements', 'undone_at']))->toBe([
        'report_id' => $report->id,
        'evidence_fingerprint' => $report->evidence_fingerprint,
        'elements' => 10,
        'undone_at' => null,
    ])->and(ExpansionReclassification::query()->firstOrFail()->created_at->toDateTimeString())->toBe('2027-01-02 10:12:00');
});

test('the restore point holds the state from before', function (): void {
    catalogueToReclassify();
    producedReport();
    $id = reclassify()?->id;

    $points = DB::table('expansion_restore_points')->orderBy('type')->orderBy('element_id')->get();

    expect($points->map(fn (stdClass $point): array => [$point->reclassification_id, $point->type, $point->element_id, $point->expansion_id, $point->origin_source])->all())->toBe([
        [$id, 'achievement', 7, 99, null],
        [$id, 'achievement', 10398, 99, null],
        [$id, 'quest', 1, 0, null],
        [$id, 'quest', 25205, 0, null],
        [$id, 'quest', 30000, 5, null],
        [$id, 'quest', 40000, 11, null],
        [$id, 'quest', 92715, -3, null],
        [$id, 'recipe', 100, 0, null],
        [$id, 'recipe', 101, 0, null],
        [$id, 'recipe', 103, 0, null],
    ]);
});

test('a later reclassification replaces the restore point, with its own changes alone', function (): void {
    catalogueToReclassify();
    producedReport();
    $first = reclassify()?->id;
    writeTestEvidence($this->evidenceDirectory, [
        'quest' => str_replace('25205,3,client,4.4.2.60895', '25205,2,client,3.4.5.63697', DATED_QUESTS),
        'achievement' => DATED_ACHIEVEMENTS,
        'recipe' => "100,9,client,10.0.0.46181\n103,7,client,8.0.1.26926\n",
        'recipe_tier' => "100,2437,0\n101,2822,9\n103,0,\n",
    ], ['quest' => "30000,70003,Zones\n"]);
    producedReport();

    $second = reclassify();

    expect($second?->elements)->toBe(2)
        ->and(DB::table('expansion_restore_points')->orderBy('type')->get()->map(fn (stdClass $point): array => array_values((array) $point))->all())->toBe([
            [$second?->id, 'quest', 25205, 3, 'blizzard', 'client', '4.4.2.60895', null, null, null],
            [$second?->id, 'recipe', 103, 99, 'none', 'client', '10.0.0.46181', null, 0, 9],
        ])
        ->and(ExpansionReclassification::query()->pluck('id')->all())->toBe([$first, $second?->id]);
});

test('a reclassification without effect keeps the previous one and its restore point', function (): void {
    catalogueToReclassify();
    producedReport();
    reclassify();
    $before = reclassificationSnapshot();

    expect(reclassify())->toBeNull()
        ->and(reclassificationSnapshot())->toBe($before);
});

test('an unchanged expansion still gets its origin', function (): void {
    WowQuest::factory()->create(['id' => 1, 'expansion_id' => 0]);
    producedReport();

    expect(reclassify()?->elements)->toBe(1)
        ->and(storedExpansions('wow_quests')[1][1])->toBe('blizzard');
});

test('an import that starts while the evidence is read still refuses', function (): void {
    catalogueToReclassify();
    producedReport();
    $before = reclassificationSnapshot();
    DB::connection()->beforeExecuting(function (string $query): void {
        if (str_starts_with($query, 'LOCK TABLE')) {
            resolve(CurrentImport::class)->mark('job-1', now()->getTimestamp());
        }
    });

    expect(refusalOf(reclassify(...)))->toBe(ReclassificationRefusal::ImportRunning)
        ->and(reclassificationSnapshot())->toBe($before);
});

test('the catalogue is locked before anything is read', function (): void {
    catalogueToReclassify();
    producedReport();
    DB::enableQueryLog();

    reclassify();

    expect(array_column(array_slice(DB::getQueryLog(), 0, 2), 'query'))->toBe([
        "SET LOCAL lock_timeout = '5s'",
        'LOCK TABLE wow_quests, wow_achievements, wow_recipes IN SHARE ROW EXCLUSIVE MODE',
    ]);
});

test('a catalogue another connection writes is refused after five seconds', function (): void {
    catalogueToReclassify();
    producedReport();
    $before = reclassificationSnapshot();
    config(['database.connections.import_probe' => config('database.connections.pgsql')]);
    DB::connection('import_probe')->beginTransaction();
    DB::connection('import_probe')->statement('LOCK TABLE wow_recipes IN ROW EXCLUSIVE MODE');
    $startedAt = hrtime(true);

    try {
        $refusal = refusalOf(reclassify(...));
    } finally {
        DB::connection('import_probe')->rollBack();
        DB::purge('import_probe');
    }

    expect($refusal)->toBe(ReclassificationRefusal::Busy)
        ->and((hrtime(true) - $startedAt) / 1e9)->toBeBetween(4.5, 8.0)
        ->and(reclassificationSnapshot())->toBe($before);
});

test('a failure while writing leaves everything as it was', function (): void {
    catalogueToReclassify();
    producedReport();
    reclassify();
    WowQuest::query()->where('id', 1)->update(['expansion_id' => 8]);
    WowRecipe::query()->where('id', 100)->update(['expansion_id' => 8]);
    $before = reclassificationSnapshot();
    DB::connection()->beforeExecuting(function (string $query): void {
        throw_if(str_starts_with($query, 'UPDATE wow_recipes'), RuntimeException::class, 'disk full');
    });

    expect(reclassify(...))->toThrow(RuntimeException::class, 'disk full')
        ->and(reclassificationSnapshot())->toBe($before)
        ->and(auditTrail())->toHaveCount(2);
});

test('an active element that disappears on the way cancels everything', function (): void {
    catalogueToReclassify();
    producedReport();
    $before = reclassificationSnapshot();
    $isLost = false;
    DB::connection()->beforeExecuting(function (string $query) use (&$isLost): void {
        if (! $isLost && str_starts_with($query, 'UPDATE wow_recipes')) {
            $isLost = true;
            DB::table('wow_quests')->where('id', 1)->update(['is_active' => false]);
        }
    });

    expect(reclassify(...))->toThrow(ActiveCatalogueChangedException::class)
        ->and($isLost)->toBeTrue()
        ->and(reclassificationSnapshot())->toBe($before);
});

test('the trace tells who applied what, and with which evidence', function (): void {
    catalogueToReclassify();
    $expansionReport = producedReport();

    $reclassification = reclassify();

    expect(array_last(auditTrail()))->toBe([
        'message' => 'Expansion reclassification applied from the admin panel',
        'context' => [
            'reclassificationId' => $reclassification?->id,
            'elements' => 10,
            'fingerprint' => $expansionReport->evidence_fingerprint,
            'actor' => '12345',
        ],
    ]);
});

test('a reclassification without effect leaves a trace and keeps what the site has in cache', function (): void {
    catalogueToReclassify();
    producedReport();
    reclassify();
    $expectedCounts = cachedDatabasePages();

    expect(reclassify())->toBeNull()
        ->and(array_last(auditTrail())['context'])->toMatchArray(['reclassificationId' => null, 'elements' => 0])
        ->and(Cache::many(array_keys($expectedCounts)))->toBe($expectedCounts);
});

test('a reclassification empties the counters and the sitemap the site has in cache', function (): void {
    catalogueToReclassify();
    producedReport();
    $keys = array_keys(cachedDatabasePages());

    reclassify();

    expect(array_filter(Cache::many($keys)))->toBe([]);
});

test('a running import is the first reason to refuse, before the evidence is read', function (): void {
    File::delete($this->evidenceDirectory.'/att/quest.csv');
    resolve(CurrentImport::class)->mark('job-1', now()->getTimestamp());

    expect(refusalOf(reclassify(...)))->toBe(ReclassificationRefusal::ImportRunning);
});
