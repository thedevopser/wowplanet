<?php

declare(strict_types=1);

use App\Application\Expansion\ExpansionReportProducer;
use App\Application\Import\CurrentImport;
use App\Models\ExpansionReport;
use App\Models\ExpansionReportItem;
use App\Models\WowQuest;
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

const REPORT_EVIDENCE = "id,expansion,method,version\n1,0,client,1.14.4.51829\n25205,3,client,4.4.2.60895\n30000,,undecided,7.3.5.25848\n92715,11,client,12.0.0.65390\n";

beforeEach(function (): void {
    $this->evidenceDirectory = useTestExpansionEvidence();
    writeQuestEvidence(REPORT_EVIDENCE);
});

afterEach(function (): void {
    removeDirectory($this->evidenceDirectory);
});

function writeQuestEvidence(string $contents): void
{
    file_put_contents(test()->evidenceDirectory.'/blizzard/quest.csv', $contents);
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
    writeQuestEvidence("id,expansion,method,version\n1,0,client,1.14.4.51829\n");
    $this->travelTo('2026-12-30 09:00:00');
    $id = produceReport($this)->assertCreated()->json('id');

    expect(expansionsPage($this)['report'])->toMatchArray([
        'id' => $id,
        'fingerprint' => substr(hash('sha256', "id,expansion,method,version\n1,0,client,1.14.4.51829\n"), 0, 8),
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
        'datedByBlizzard' => 3,
        'unchanged' => 1,
        'moved' => 1,
        'firstDated' => 0,
        'unclassified' => 2,
        'invalid' => 1,
        'proposedUnclassified' => 2,
    ]])
        ->and($props['totals'])->toBe(['active' => 5, 'datedByBlizzard' => 3, 'moved' => 1, 'proposedUnclassified' => 2])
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

test('evidence that is missing or broken refuses the report and names the file', function (?string $contents): void {
    questsOfEveryNature();
    $path = $this->evidenceDirectory.'/blizzard/quest.csv';
    $contents === null ? File::delete($path) : file_put_contents($path, $contents);

    produceReport($this)
        ->assertUnprocessable()
        ->assertJson(['file' => $path]);

    expect(ExpansionReport::query()->count())->toBe(0)
        ->and(auditTrail())->toBe([]);
})->with([
    'missing' => [null],
    'empty' => [''],
    'wrong header' => ["id,expansion\n1,0\n"],
    'expansion out of range' => ["id,expansion,method,version\n1,12,client,4.4.2.60895\n"],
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
        'context' => ['reportId' => $id, 'fingerprint' => hash('sha256', REPORT_EVIDENCE), 'actor' => '12345'],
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

    writeQuestEvidence("id,expansion,method,version\n".implode('', array_map(fn (int $id): string => $id.",3,client,4.4.2.60895\n", range(101, 160))));
    produceReport($this)->assertCreated();

    $props = expansionsPage($this, '?view=changes&from=0&to=3&page=2');

    expect($props['view'])->toBe('changes')
        ->and($props['changes'])->toMatchArray(['nature' => 'moved', 'from' => '0', 'to' => '3', 'page' => 2, 'pageCount' => 2, 'perPage' => 50, 'total' => 60])
        ->and(array_column($props['changes']['items'], 'id'))->toBe(range(151, 160))
        ->and(expansionsPage($this, '?view=changes&page=9')['changes']['page'])->toBe(2)
        ->and(expansionsPage($this, '?view=changes&page=-1')['changes']['page'])->toBe(1)
        ->and(expansionsPage($this, '?view=unknown')['view'])->toBe('summary');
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
        ->and($props['changes']['natures'])->toBe(['moved' => 1, 'invalid' => 1, 'unclassified' => 2]);
});
