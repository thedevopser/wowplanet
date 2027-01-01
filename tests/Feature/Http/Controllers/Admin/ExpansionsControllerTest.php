<?php

declare(strict_types=1);

use App\Application\Expansion\ExpansionReportProducer;
use App\Application\Import\CurrentImport;
use App\Models\ExpansionReport;
use App\Models\ExpansionReportItem;
use App\Models\WowAchievement;
use App\Models\WowAppearance;
use App\Models\WowMount;
use App\Models\WowPet;
use App\Models\WowQuest;
use App\Models\WowRecipe;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

const KALIMDOR_QUEST = 25205;

const UNDECIDED_QUEST = 30000;

const QUEST_WITHOUT_EVIDENCE = 40000;

const INVALID_QUEST = 92715;

const REPORT_EVIDENCE = "1,0,client,1.14.4.51829\n25205,3,client,4.4.2.60895\n30000,,undecided,7.3.5.25848\n92715,11,client,12.0.0.65390\n";

beforeEach(function (): void {
    $this->evidenceDirectory = useTestExpansionEvidence();
    writeQuestEvidence(REPORT_EVIDENCE);
});

afterEach(function (): void {
    removeDirectory($this->evidenceDirectory);
});

/**
 * @param  array<string, string>  $attLines
 * @return array<string, string>
 */
function writeQuestEvidence(string $lines, array $attLines = []): array
{
    return writeTestEvidence(test()->evidenceDirectory, ['quest' => $lines], $attLines);
}

function activeQuest(int $id, int $expansion, string $name = 'Quest', bool $active = true): void
{
    WowQuest::factory()->create(['id' => $id, 'expansion_id' => $expansion, 'name_fr' => $name, 'is_active' => $active]);
}

/**
 * One quest of each nature, and an inactive one.
 */
function questsOfEveryNature(): void
{
    activeQuest(1, 0, 'Unchanged');
    activeQuest(KALIMDOR_QUEST, 0, 'Le loup et le kodo');
    activeQuest(UNDECIDED_QUEST, 5, 'Undecided');
    activeQuest(QUEST_WITHOUT_EVIDENCE, 11, 'Unknown');
    activeQuest(INVALID_QUEST, -3, 'Sur invitation uniquement ?');
    activeQuest(2, 0, 'Inactive', active: false);
}

/**
 * One element of each type Blizzard dates, one it does not, and recipes of every tier.
 */
function elementsOfEveryType(): void
{
    questsOfEveryNature();
    WowAchievement::factory()->create(['id' => 7, 'name_fr' => 'Le fief', 'expansion_id' => 99]);
    WowAchievement::factory()->create(['id' => 8, 'name_fr' => 'Mal rangé', 'expansion_id' => 0]);
    WowAppearance::factory()->create(['id' => 50, 'name_fr' => 'Cape', 'item_id' => 701, 'expansion_id' => null]);
    WowAppearance::factory()->create(['id' => 52, 'name_fr' => 'Heaume', 'item_id' => 703, 'expansion_id' => null]);
    WowMount::factory()->create(['id' => 6, 'name_fr' => 'Cheval bai', 'source_spell_id' => 458]);
    WowMount::factory()->create(['id' => 9, 'name_fr' => 'Monture inconnue', 'source_spell_id' => 999]);
    WowPet::factory()->create(['id' => 39, 'name_fr' => 'Écureuil mécanique', 'creature_id' => 2671]);
    WowPet::factory()->create(['id' => 2, 'name_fr' => 'Sans créature', 'creature_id' => null]);
    WowRecipe::factory()->create(['id' => 100, 'name_fr' => 'Heaume en cuivre', 'expansion_id' => 0, 'wowhead_spell_id' => 3000]);
    WowRecipe::factory()->create(['id' => 101, 'name_fr' => 'À son palier', 'expansion_id' => 0, 'wowhead_spell_id' => 3001]);
    WowRecipe::factory()->create(['id' => 102, 'name_fr' => 'Absente des paliers', 'expansion_id' => 0, 'wowhead_spell_id' => 3002]);
    WowRecipe::factory()->create(['id' => 103, 'name_fr' => 'Palier zéro', 'expansion_id' => 0, 'wowhead_spell_id' => 3003]);
    WowRecipe::factory()->create(['id' => 104, 'name_fr' => 'Palier à venir', 'expansion_id' => 0, 'wowhead_spell_id' => 3004]);

    writeTestEvidence(test()->evidenceDirectory, [
        'quest' => REPORT_EVIDENCE,
        'achievement' => "7,5,category,12.1.7.71586\n8,2,client,3.4.5.63697\n",
        'appearance' => "50,1,item,2.5.6.71321\n52,,undecided,7.3.5.25848\n",
        'mount' => "6,0,spell,1.14.4.51829\n9,,undecided,7.3.5.25848\n",
        'pet' => "2,,undecided,7.3.5.25848\n39,1,spell,2.5.6.71321\n",
        'recipe' => "100,9,client,10.0.0.46181\n101,0,spell,1.14.4.51829\n102,9,client,10.0.0.46181\n103,9,client,10.0.0.46181\n104,9,client,10.0.0.46181\n",
        'recipe_tier' => "100,2437,0\n101,2437,0\n103,0,\n104,2999,12\n",
    ]);
}

function produceReport(TestCase $testCase): TestResponse
{
    return $testCase->withSession(adminSession())->postJson('/api/admin/expansion-reports');
}

/**
 * @return array<string, mixed>
 */
function expansionsPage(TestCase $testCase, string $query = ''): array
{
    $props = [];

    $testCase->withSession(adminSession())
        ->get('/admin/expansions'.$query)
        ->assertOk()
        ->assertInertia(function (Assert $assert) use (&$props): Assert {
            $props = $assert->toArray()['props'];

            return $assert->component('AdminExpansionsPage');
        });

    return $props;
}

test('without a report the page only says so', function (): void {
    expect(expansionsPage($this))->toMatchArray(['report' => null, 'summary' => null, 'changes' => null]);
});

test('the page shows the last report with its date and its evidence', function (): void {
    $this->travelTo('2026-12-29 18:40:00');
    produceReport($this)->assertCreated();
    $files = writeQuestEvidence("1,0,client,1.14.4.51829\n");
    $this->travelTo('2026-12-30 09:00:00');
    $id = produceReport($this)->assertCreated()->json('id');

    expect(expansionsPage($this)['report'])->toMatchArray([
        'id' => $id,
        'fingerprint' => substr(hash('sha256', implode('', $files)), 0, 8),
    ])->and(expansionsPage($this)['report']['createdAt'])->toStartWith('2026-12-30T09:00:00');
});

test('a quest takes the expansion Blizzard proves, whatever its zone', function (): void {
    questsOfEveryNature();

    produceReport($this)->assertCreated();

    expect(expansionsPage($this, '?view=changes')['changes']['items'])->toBe([[
        'type' => 'quest',
        'id' => KALIMDOR_QUEST,
        'name' => 'Le loup et le kodo',
        'current' => 0,
        'proposed' => 3,
        'source' => 'blizzard',
        'method' => 'client',
        'version' => '4.4.2.60895',
        'blizzard' => 3,
        'attPatch' => null,
        'att' => null,
        'arrival' => null,
        'wowheadId' => KALIMDOR_QUEST,
    ]]);
});

test('a quest Blizzard does not date is proposed as unclassified', function (): void {
    questsOfEveryNature();

    produceReport($this)->assertCreated();

    $items = expansionsPage($this, '?view=changes&nature=unclassified')['changes']['items'];

    expect(array_column($items, 'id'))->toBe([UNDECIDED_QUEST, QUEST_WITHOUT_EVIDENCE])
        ->and(array_column($items, 'proposed'))->toBe([99, 99])
        ->and(array_column($items, 'source'))->toBe(['none', 'none'])
        ->and(array_column($items, 'method'))->toBe(['undecided', null]);
});

test('a quest whose expansion does not exist is listed with its raw value, and the report goes on', function (): void {
    questsOfEveryNature();

    produceReport($this)->assertCreated();

    expect(expansionsPage($this, '?view=changes&nature=invalid')['changes']['items'])->toHaveCount(1)
        ->and(expansionsPage($this, '?view=changes&nature=invalid')['changes']['items'][0])->toMatchArray(['id' => INVALID_QUEST, 'current' => -3, 'proposed' => 11])
        ->and(expansionsPage($this)['summary']['types'][0]['active'])->toBe(5);
});

test('the natures add up to the active quests, and the inactive ones are counted nowhere', function (): void {
    questsOfEveryNature();

    produceReport($this)->assertCreated();
    $props = expansionsPage($this);

    expect($props['summary']['types'])->toBe([[
        'type' => 'quest',
        'active' => 5,
        'unchanged' => 1,
        'moved' => 1,
        'firstDated' => 0,
        'unclassified' => 2,
        'invalid' => 1,
        'changed' => 4,
        'proposedUnclassified' => 2,
    ]])
        ->and($props['totals'])->toBe(['active' => 5, 'moved' => 1, 'proposedUnclassified' => 2])
        ->and($props['summary']['expansions'][0])->toBe(['expansion' => 0, 'before' => 2, 'after' => 1])
        ->and($props['summary']['expansions'][3])->toBe(['expansion' => 3, 'before' => 0, 'after' => 1])
        ->and(ExpansionReportItem::query()->pluck('element_id')->all())->not->toContain(1, 2);
});

test('producing a report leaves every line of the catalogue as it was, without a network call', function (): void {
    questsOfEveryNature();
    $before = DB::table('wow_quests')->orderBy('id')->get()->toJson();
    Http::fake();
    $this->travel(1)->hours();

    produceReport($this)->assertCreated();

    expect(DB::table('wow_quests')->orderBy('id')->get()->toJson())->toBe($before);
    Http::assertNothingSent();
});

test('evidence that is missing or broken refuses the report and names the file', function (string $file, ?string $contents): void {
    questsOfEveryNature();
    $path = sprintf('%s/%s.csv', $this->evidenceDirectory, $file);
    $contents === null ? File::delete($path) : file_put_contents($path, $contents);

    produceReport($this)
        ->assertUnprocessable()
        ->assertJson(['file' => $path]);

    expect(ExpansionReport::query()->count())->toBe(0)
        ->and(auditTrail())->toBe([]);
})->with([
    'missing' => ['blizzard/quest', null],
    'empty' => ['blizzard/quest', ''],
    'wrong header' => ['blizzard/quest', "id,expansion\n1,0\n"],
    'expansion out of range' => ['blizzard/quest', "id,expansion,method,version\n1,12,client,4.4.2.60895\n"],
    'tiers missing' => ['blizzard/recipe_tier', null],
    'mounts unreadable' => ['blizzard/mount', "id,expansion,method,version\n6,0,spell\n"],
    'achievements missing' => ['blizzard/achievement', null],
    'appearances missing' => ['blizzard/appearance', null],
    'pets missing' => ['blizzard/pet', null],
    'recipes missing' => ['blizzard/recipe', null],
    'ATT pets missing' => ['att/pet', null],
    'ATT quests empty' => ['att/quest', ''],
    'ATT patch out of range' => ['att/mount', "id,patch,filing\n6,130000,Zones\n"],
]);

test('a running import refuses the report', function (): void {
    questsOfEveryNature();
    resolve(CurrentImport::class)->mark('job-1', now()->getTimestamp());

    produceReport($this)->assertConflict()->assertJsonStructure(['message']);

    expect(ExpansionReport::query()->count())->toBe(0);
});

test('a failure while writing leaves no part of the report, and the previous one stays shown', function (): void {
    questsOfEveryNature();
    $previous = produceReport($this)->assertCreated()->json('id');
    $items = ExpansionReportItem::query()->count();
    $failing = true;
    DB::connection()->beforeExecuting(function (string $query) use (&$failing): void {
        throw_if($failing && str_contains($query, 'insert into "expansion_report_items"'), RuntimeException::class, 'disk full');
    });

    produceReport($this)->assertServerError();
    $failing = false;

    expect(expansionsPage($this)['report']['id'])->toBe($previous)
        ->and(ExpansionReport::query()->count())->toBe(1)
        ->and(ExpansionReportItem::query()->count())->toBe($items)
        ->and(auditTrail())->toHaveCount(1);
});

test('the catalogue is read and the report written in one repeatable read transaction', function (): void {
    config(['database.connections.report_probe' => config('database.connections.pgsql')]);
    $queries = [];
    DB::connection('report_probe')->beforeExecuting(function (string $query) use (&$queries): void {
        $queries[] = strtolower($query);
        throw_if(str_contains($query, 'from "wow_quests"'), RuntimeException::class, 'roll back once everything has been seen');
    });
    $session = adminSession();
    DB::setDefaultConnection('report_probe');

    try {
        $this->withSession($session);
        rescue(fn () => resolve(ExpansionReportProducer::class)->produce('12345'), report: false);
    } finally {
        DB::setDefaultConnection('pgsql');
        DB::purge('report_probe');
    }

    expect($queries[0])->toBe('set transaction isolation level repeatable read')
        ->and(implode("\n", $queries))->toContain('from "wow_quests"', 'insert into "expansion_reports"');
});

test('a report leaves the trace of who produced it', function (): void {
    $id = produceReport($this)->assertCreated()->json('id');

    expect(auditTrail())->toBe([[
        'message' => 'Expansion report produced from the admin panel',
        'context' => ['reportId' => $id, 'fingerprint' => hash('sha256', implode('', writeQuestEvidence(REPORT_EVIDENCE))), 'actor' => '12345'],
    ]]);
});

test('only the administrator produces a report', function (?string $bnetUserId): void {
    $session = $bnetUserId === null ? [] : playerSession($bnetUserId);

    $this->withSession($session)->postJson('/api/admin/expansion-reports')->assertForbidden();

    expect(ExpansionReport::query()->count())->toBe(0);
})->with(['anonymous' => [null], 'a player' => ['42']]);

test('the filters keep the quests that match them', function (string $query, array $expected, int $total): void {
    questsOfEveryNature();
    activeQuest(4, 2, 'To Cataclysm too');
    writeQuestEvidence(str_replace("1.14.4.51829\n", "1.14.4.51829\n4,3,client,4.4.2.60895\n", REPORT_EVIDENCE));
    produceReport($this)->assertCreated();

    $changes = expansionsPage($this, '?view=changes'.$query)['changes'];

    expect(array_column($changes['items'], 'id'))->toBe($expected)
        ->and($changes['total'])->toBe($total);
})->with([
    'no filter' => ['', [4, KALIMDOR_QUEST], 2],
    'current expansion' => ['&from=0', [KALIMDOR_QUEST], 1],
    'proposed expansion' => ['&to=3', [4, KALIMDOR_QUEST], 2],
    'a single move' => ['&nature=moved&from=2&to=3', [4], 1],
    'an invalid expansion' => ['&nature=invalid&from=-3', [INVALID_QUEST], 1],
    'no match' => ['&from=7', [], 0],
    'unknown values are ignored' => ['&nature=removed&from=77&to=abc&page=zero', [4, KALIMDOR_QUEST], 2],
    'a list instead of a value' => ['&nature[]=invalid&from[]=0', [4, KALIMDOR_QUEST], 2],
]);

test('an address gives back its view, its filters and its page', function (): void {
    foreach (range(101, 160) as $id) {
        activeQuest($id, 0);
    }

    writeQuestEvidence(implode('', array_map(fn (int $id): string => $id.",3,client,4.4.2.60895\n", range(101, 160))));
    produceReport($this)->assertCreated();

    $props = expansionsPage($this, '?view=changes&from=0&to=3&page=2');

    expect($props['view'])->toBe('changes')
        ->and($props['changes'])->toMatchArray(['nature' => 'moved', 'from' => '0', 'to' => '3', 'page' => 2, 'pageCount' => 2, 'perPage' => 50, 'total' => 60])
        ->and(array_column($props['changes']['items'], 'id'))->toBe(range(151, 160))
        ->and(expansionsPage($this, '?view=changes&page=9')['changes']['page'])->toBe(2)
        ->and(expansionsPage($this, '?view=changes&page=-1')['changes']['page'])->toBe(1)
        ->and(expansionsPage($this, '?view=unknown')['view'])->toBe('summary');
});

test('the six types are reported, and add up to the whole base', function (): void {
    elementsOfEveryType();

    produceReport($this)->assertCreated();
    $props = expansionsPage($this);
    $columns = ['active', 'unchanged', 'moved', 'firstDated', 'unclassified', 'invalid'];
    $figures = array_map(fn (array $row): array => array_values(array_intersect_key($row, array_flip($columns))), array_column($props['summary']['types'], null, 'type'));

    expect($figures)->toBe([
        'quest' => [5, 1, 1, 0, 2, 1],
        'achievement' => [2, 0, 1, 1, 0, 0],
        'appearance' => [2, 0, 0, 1, 1, 0],
        'mount' => [2, 0, 0, 1, 1, 0],
        'pet' => [2, 0, 0, 1, 1, 0],
        'recipe' => [5, 2, 0, 0, 3, 0],
    ])
        ->and($props['summary']['whole'])->toMatchArray(['active' => 18, 'unchanged' => 3, 'moved' => 2, 'firstDated' => 4, 'unclassified' => 8, 'invalid' => 1])
        ->and($props['totals'])->toBe(['active' => 18, 'moved' => 2, 'proposedUnclassified' => 8])
        ->and($props['report']['missingTypes'])->toBe([]);
});

test('the expansions before and after are those of the type chosen', function (): void {
    elementsOfEveryType();
    produceReport($this)->assertCreated();

    $mounts = expansionsPage($this, '?type=mount')['summary'];

    expect($mounts['type'])->toBe('mount')
        ->and($mounts['expansions'][0])->toBe(['expansion' => 0, 'before' => 0, 'after' => 1])
        ->and(array_slice($mounts['expansions'], 12))->toBe([
            ['expansion' => 99, 'before' => 0, 'after' => 1],
            ['expansion' => null, 'before' => 2, 'after' => 0],
        ])
        ->and(expansionsPage($this)['summary']['type'])->toBe('quest')
        ->and(expansionsPage($this, '?type=decor')['summary']['type'])->toBe('quest');
});

test('a recipe stays at its tier, and the ones that arrived with another expansion are listed apart', function (): void {
    elementsOfEveryType();
    produceReport($this)->assertCreated();

    $changes = expansionsPage($this, '?view=changes&nature=off_tier')['changes'];

    expect($changes['type'])->toBe('recipe')
        ->and($changes['natures']['off_tier'])->toBe(1)
        ->and($changes['total'])->toBe(1)
        ->and($changes['items'])->toBe([[
            'type' => 'recipe',
            'id' => 100,
            'name' => 'Heaume en cuivre',
            'current' => 0,
            'proposed' => 0,
            'source' => 'tier',
            'method' => 'client',
            'version' => '10.0.0.46181',
            'blizzard' => 9,
            'attPatch' => null,
            'att' => null,
            'arrival' => 9,
            'wowheadId' => 3000,
        ]])
        ->and(ExpansionReportItem::query()->where('element_id', 100)->firstOrFail()->tier_id)->toBe(2437);
});

test('a recipe whose tier is not recognised is listed as unclassified, never as Classic', function (): void {
    elementsOfEveryType();
    produceReport($this)->assertCreated();

    $items = expansionsPage($this, '?view=changes&nature=unclassified&type=recipe')['changes']['items'];

    expect(array_column($items, 'id'))->toBe([102, 103, 104])
        ->and(array_unique(array_column($items, 'proposed')))->toBe([99])
        ->and(array_unique(array_column($items, 'source')))->toBe(['none']);
});

test('the list goes by type in the order of the summary, then by identifier', function (): void {
    elementsOfEveryType();
    produceReport($this)->assertCreated();

    $changes = expansionsPage($this, '?view=changes&nature=unclassified')['changes'];

    expect(array_map(fn (array $item): string => $item['type'].' '.$item['id'], $changes['items']))->toBe([
        'quest 30000', 'quest 40000', 'appearance 52', 'mount 9', 'pet 2', 'recipe 102', 'recipe 103', 'recipe 104',
    ])->and($changes['type'])->toBeNull();
});

test('a type keeps its own elements alone', function (): void {
    elementsOfEveryType();
    produceReport($this)->assertCreated();

    $changes = expansionsPage($this, '?view=changes&type=achievement')['changes'];

    expect($changes['type'])->toBe('achievement')
        ->and(array_column($changes['items'], 'id'))->toBe([8])
        ->and($changes['total'])->toBe(1);
});

test('each element carries the identifier of its page on Wowhead, when it has one', function (): void {
    elementsOfEveryType();
    produceReport($this)->assertCreated();

    $items = [
        ...expansionsPage($this, '?view=changes')['changes']['items'],
        ...expansionsPage($this, '?view=changes&nature=unclassified')['changes']['items'],
    ];
    $identifiers = [];

    foreach ($items as $item) {
        $identifiers[$item['type'].' '.$item['id']] = $item['wowheadId'];
    }

    expect($identifiers)->toMatchArray(['achievement 8' => 8, 'appearance 52' => 703, 'mount 9' => 999, 'pet 2' => null, 'recipe 102' => 3002]);
});

test('no table of the catalogue changes when a report is produced', function (): void {
    elementsOfEveryType();
    $tables = ['wow_quests', 'wow_achievements', 'wow_appearances', 'wow_mounts', 'wow_pets', 'wow_recipes'];
    $snapshot = fn (): array => array_map(fn (string $table): string => DB::table($table)->orderBy('id')->get()->toJson(), $tables);
    $before = $snapshot();
    $this->travel(1)->hours();

    produceReport($this)->assertCreated();

    expect($snapshot())->toBe($before);
});

test('a report older than a type says so', function (): void {
    questsOfEveryNature();
    produceReport($this)->assertCreated();

    expect(expansionsPage($this)['report']['missingTypes'])->toBe(['achievement', 'appearance', 'mount', 'pet', 'recipe'])
        ->and(array_column(expansionsPage($this)['summary']['types'], 'type'))->toBe(['quest']);
});

test('the filters offer every expansion, and the odd values the report holds', function (): void {
    questsOfEveryNature();
    produceReport($this)->assertCreated();

    $props = expansionsPage($this, '?view=changes');
    $known = array_map(strval(...), range(0, 11));

    expect($props['changes']['fromValues'])->toBe([...$known, '-3'])
        ->and($props['changes']['toValues'])->toBe([...$known, '99'])
        ->and($props['expansionNames'][3])->toBe('Cataclysm')
        ->and($props['changes']['moves'])->toBe([['type' => 'quest', 'from' => 0, 'to' => 3, 'elements' => 1]])
        ->and($props['changes']['natures'])->toBe(['moved' => 1, 'invalid' => 1, 'unclassified' => 2, 'off_tier' => 0]);
});

/**
 * What a list shows of each element, reduced to the columns of the test.
 *
 * @param  list<array<string, mixed>>  $items
 * @return list<list<mixed>>
 */
function columnsOf(array $items, string ...$columns): array
{
    return array_map(fn (array $item): array => array_map(fn (string $column): mixed => $item[$column], $columns), $items);
}

test('ATT dates what Blizzard does not, and what no source dates stays unclassified', function (): void {
    questsOfEveryNature();
    activeQuest(50000, 0, 'Known to ATT without a patch');
    writeQuestEvidence(REPORT_EVIDENCE, ['quest' => "30000,70003,Zones\n40000,40003,Zones\n50000,,Unsorted\n"]);

    produceReport($this)->assertCreated();

    expect(columnsOf(expansionsPage($this, '?view=changes')['changes']['items'], 'id', 'proposed', 'source', 'attPatch', 'att'))->toBe([
        [KALIMDOR_QUEST, 3, 'blizzard', null, null],
        [UNDECIDED_QUEST, 6, 'att', 70003, 6],
        [QUEST_WITHOUT_EVIDENCE, 3, 'att', 40003, 3],
    ])->and(columnsOf(expansionsPage($this, '?view=changes&nature=unclassified')['changes']['items'], 'id', 'source'))->toBe([[50000, 'none']]);
});

test('two sources that give two expansions are listed, and Blizzard wins', function (): void {
    elementsOfEveryType();
    writeTestEvidence($this->evidenceDirectory, [
        'quest' => "1,2,client,3.4.5.63697\n25205,3,client,4.4.2.60895\n30000,,undecided,7.3.5.25848\n",
        'mount' => "6,0,spell,1.14.4.51829\n",
        'recipe' => "100,7,client,8.0.1.26926\n",
        'recipe_tier' => "100,2437,0\n",
    ], [
        'quest' => "1,40003,Zones\n25205,40300,Zones\n30000,70003,Zones\n",
        'mount' => "6,20001,Zones\n",
        'recipe' => "100,90001,Craftables\n",
    ]);
    produceReport($this)->assertCreated();

    $disagreements = expansionsPage($this, '?view=disagreements')['disagreements'];

    expect(columnsOf($disagreements['items'], 'type', 'id', 'blizzard', 'att', 'attPatch', 'proposed'))->toBe([
        ['quest', 1, 2, 3, 40003, 2],
        ['mount', 6, 0, 1, 20001, 0],
        ['recipe', 100, 7, 8, 90001, 0],
    ])
        ->and($disagreements)->toMatchArray(['type' => null, 'total' => 3, 'page' => 1, 'pageCount' => 1, 'perPage' => 50])
        ->and($disagreements['counts'])->toBe(['quest' => 1, 'achievement' => 0, 'appearance' => 0, 'mount' => 1, 'pet' => 0, 'recipe' => 1]);

    $mounts = expansionsPage($this, '?view=disagreements&type=mount')['disagreements'];

    expect($mounts['type'])->toBe('mount')
        ->and(array_column($mounts['items'], 'id'))->toBe([6])
        ->and($mounts['counts']['quest'])->toBe(1)
        ->and(expansionsPage($this, '?view=disagreements&type=decor')['disagreements']['total'])->toBe(3);
});

test('a recipe Blizzard leaves undecided is outside its tier when ATT says so', function (): void {
    elementsOfEveryType();
    writeTestEvidence($this->evidenceDirectory, [
        'recipe' => "100,,undecided,7.3.5.25848\n101,,undecided,7.3.5.25848\n",
        'recipe_tier' => "100,2437,0\n101,2437,0\n",
    ], ['recipe' => "100,60002,Craftables\n101,10001,Craftables\n"]);
    produceReport($this)->assertCreated();

    $changes = expansionsPage($this, '?view=changes&nature=off_tier')['changes'];

    expect(columnsOf($changes['items'], 'id', 'proposed', 'arrival'))->toBe([[100, 0, 5]])
        ->and($changes['natures']['off_tier'])->toBe(1);
});

/**
 * Achievements no client settles: ATT gives Legion, Legion, Draenor, Midnight, then nothing.
 * 4912 comes before Draenor, 10402 is already classified, 10403 is dated by its category.
 */
function achievementsBetweenDraenorAndLegion(): void
{
    foreach ([10397, 10398, 10399, 10400, 10401] as $id) {
        WowAchievement::factory()->create(['id' => $id, 'expansion_id' => 99]);
    }

    WowAchievement::factory()->create(['id' => 4912, 'expansion_id' => 99]);
    WowAchievement::factory()->create(['id' => 10402, 'expansion_id' => 6]);
    WowAchievement::factory()->create(['id' => 10403, 'expansion_id' => 99]);
    writeTestEvidence(test()->evidenceDirectory, [
        'achievement' => "4912,,silent_category,12.1.7.71586\n".implode('', array_map(fn (int $id): string => $id.",,silent_category,12.1.7.71586\n", range(10397, 10402)))."10403,6,category,12.1.7.71586\n",
    ], ['achievement' => "4912,40003,Zones\n10397,70003,Zones\n10398,70003,Zones\n10399,60002,Zones\n10400,120001,Zones\n10401,,Zones\n10402,60002,Zones\n10403,60002,Zones\n"]);
}

test('the achievements no client settles are compared with the order of their identifiers', function (): void {
    achievementsBetweenDraenorAndLegion();
    produceReport($this)->assertCreated();

    $all = expansionsPage($this, '?view=draenor-legion&scope=all')['draenorLegion'];

    expect(columnsOf($all['items'], 'id', 'att', 'proposed', 'byIdentifier', 'isSame'))->toBe([
        [10397, 6, 6, 5, false],
        [10398, 6, 6, 6, true],
        [10399, 5, 5, 6, false],
        [10400, 11, 6, 6, false],
        [10401, null, 6, 6, false],
    ])
        ->and(array_column($all['items'], 'source'))->toBe(['att', 'att', 'att', 'identifier_order', 'identifier_order'])
        ->and($all)->toMatchArray(['scope' => 'all', 'total' => 5, 'counts' => ['same' => 1, 'other' => 2, 'neither' => 2]]);

    $different = expansionsPage($this, '?view=draenor-legion')['draenorLegion'];

    expect(array_column($different['items'], 'id'))->toBe([10397, 10399, 10400, 10401])
        ->and($different)->toMatchArray(['scope' => 'different', 'total' => 4, 'counts' => ['same' => 1, 'other' => 2, 'neither' => 2]])
        ->and(expansionsPage($this, '?view=draenor-legion&scope=same')['draenorLegion']['scope'])->toBe('different');
});

test('an achievement ATT places in another era takes the expansion of its identifier, whatever it has today', function (int $current): void {
    foreach ([10397, 10398, 12021] as $id) {
        WowAchievement::factory()->create(['id' => $id, 'expansion_id' => $current]);
    }

    writeTestEvidence($this->evidenceDirectory, [
        'achievement' => "10397,,silent_category,12.1.7.71586\n10398,,silent_category,12.1.7.71586\n12021,,undecided,7.3.5.25848\n",
    ], ['achievement' => "10397,100002,Zones\n10398,100002,Zones\n12021,30100,Zones\n"]);
    $report = produceReport($this)->assertCreated()->json('id');

    $counts = DB::table('expansion_report_counts')->where('report_id', $report)->where('type', 'achievement')
        ->orderBy('proposed_expansion')->get(['proposed_expansion', 'source', 'elements']);

    expect($counts->map(fn (stdClass $count): array => array_values((array) $count))->all())->toBe([
        [2, 'att', 1],
        [5, 'identifier_order', 1],
        [6, 'identifier_order', 1],
    ]);
})->with(['unclassified' => [99], 'already in Legion' => [6]]);

test('the sample holds ten classified elements of each type, the same at every reading', function (): void {
    foreach (range(1, 30) as $id) {
        activeQuest($id, 0);
        WowMount::factory()->create(['id' => $id]);
    }

    $dated = implode('', array_map(fn (int $id): string => $id.",0,client,1.14.4.51829\n", range(1, 15)));
    writeTestEvidence($this->evidenceDirectory, ['quest' => $dated, 'mount' => $dated]);
    produceReport($this)->assertCreated();

    $sample = expansionsPage($this, '?view=sample')['sample'];

    expect(array_count_values(array_column($sample['items'], 'type')))->toBe(['quest' => 10, 'mount' => 10])
        ->and(array_column($sample['items'], 'proposed'))->not->toContain(99)
        ->and($sample['type'])->toBe('quest')
        ->and(expansionsPage($this, '?view=sample')['sample'])->toBe($sample)
        ->and(expansionsPage($this, '?view=sample&type=mount')['sample'])->toBe([...$sample, 'type' => 'mount']);
});

test('the sample hides the current expansion of its elements', function (): void {
    elementsOfEveryType();
    produceReport($this)->assertCreated();

    $props = expansionsPage($this, '?view=sample');

    expect($props['sample']['items'])->toHaveCount(10)
        ->and($props['sample']['items'])->each->toHaveKeys(['type', 'id', 'name', 'proposed', 'source', 'method', 'version', 'attPatch', 'wowheadId'])
        ->and($props['sample']['items'])->each->toHaveCount(9)
        ->and([$props['summary'], $props['changes'], $props['disagreements'], $props['draenorLegion']])->toBe([null, null, null, null]);
});

test('a listed element that is drawn appears once', function (): void {
    activeQuest(KALIMDOR_QUEST, 0);
    produceReport($this)->assertCreated();

    expect(ExpansionReportItem::query()->where('in_sample', true)->pluck('element_id')->all())->toBe([KALIMDOR_QUEST])
        ->and(expansionsPage($this, '?view=changes')['changes']['total'])->toBe(1);
});

test('a report made without ATT nor a sample says so', function (): void {
    questsOfEveryNature();
    produceReport($this)->assertCreated();
    $before = expansionsPage($this)['report']['hasSample'];
    ExpansionReportItem::query()->update(['in_sample' => false]);

    expect($before)->toBeTrue()
        ->and(expansionsPage($this)['report']['hasSample'])->toBeFalse()
        ->and(expansionsPage($this, '?view=sample')['sample']['items'])->toBe([]);
});
