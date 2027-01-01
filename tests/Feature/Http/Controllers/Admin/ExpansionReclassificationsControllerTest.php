<?php

declare(strict_types=1);

use App\Application\Import\CurrentImport;
use App\Models\ExpansionReclassification;
use App\Models\ExpansionReport;
use App\Models\WowAchievement;
use App\Models\WowQuest;
use App\Models\WowRecipe;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

beforeEach(function (): void {
    $this->evidenceDirectory = useTestExpansionEvidence();
    writeTestEvidence($this->evidenceDirectory, [
        'quest' => "1,0,client,1.14.4.51829\n25205,3,client,4.4.2.60895\n",
        'achievement' => "7,5,category,12.1.7.71586\n",
        'recipe_tier' => "100,2437,9\n",
    ]);
    WowQuest::factory()->create(['id' => 1, 'expansion_id' => 0]);
    WowQuest::factory()->create(['id' => 25205, 'expansion_id' => 0]);
    WowAchievement::factory()->create(['id' => 7, 'expansion_id' => 99]);
    WowRecipe::factory()->create(['id' => 100, 'expansion_id' => 0]);
});

afterEach(function (): void {
    removeDirectory($this->evidenceDirectory);
});

function askForReport(TestCase $testCase): TestResponse
{
    return $testCase->withSession(adminSession())->postJson('/api/admin/expansion-reports')->assertCreated();
}

function applyReclassification(TestCase $testCase): TestResponse
{
    return $testCase->withSession(adminSession())->postJson('/api/admin/expansion-reclassifications');
}

function undoFromThePanel(TestCase $testCase, int|string $id): TestResponse
{
    return $testCase->withSession(adminSession())->postJson(sprintf('/api/admin/expansion-reclassifications/%s/undo', $id));
}

/**
 * @return array<string, mixed>|null
 */
function reclassificationProp(TestCase $testCase, string $query = ''): ?array
{
    return $testCase->withSession(adminSession())->get('/admin/expansions'.$query)->assertOk()->inertiaProps('reclassification');
}

function expectNothingReclassified(): void
{
    expectNoOriginLeft();
    expect(ExpansionReclassification::query()->count())->toBe(0);
}

function expectNoOriginLeft(): void
{
    expect(DB::table('wow_quests')->whereNotNull('origin_source')->count())->toBe(0)
        ->and(WowQuest::query()->findOrFail(25205)->expansion_id)->toBe(0);
}

test('the administrator applies what the report proposes', function (): void {
    askForReport($this);

    $response = applyReclassification($this)->assertCreated();

    expect($response->json())->toBe(['id' => ExpansionReclassification::query()->firstOrFail()->id, 'elements' => 4])
        ->and(WowQuest::query()->findOrFail(25205)->expansion_id)->toBe(3);
});

test('a second reclassification answers that nothing changed', function (): void {
    askForReport($this);
    applyReclassification($this);
    $latest = reclassificationProp($this)['latest'] ?? null;
    $this->travel(1)->hours();

    applyReclassification($this)->assertOk()->assertExactJson(['id' => null, 'elements' => 0]);

    expect(reclassificationProp($this)['latest'] ?? null)->toBe($latest);
});

test('a refusal says why, and nothing is written', function (Closure $prepare, int $status, string $reason): void {
    $prepare->call($this);

    $response = applyReclassification($this)->assertStatus($status);

    expect($response->json('reason'))->toBe($reason)
        ->and($response->json('message'))->toBeString()->not->toBeEmpty()
        ->and($response->json())->not->toHaveKey('file')
        ->and(reclassificationProp($this))->toMatchArray([
            'refusal' => ['reason' => $reason, 'file' => null],
            'importRunning' => $reason === 'import_running',
        ]);
    expectNothingReclassified();
})->with([
    'no report' => [fn (): null => null, 422, 'report_missing'],
    'other evidence' => [function (): void {
        askForReport($this);
        writeTestEvidence($this->evidenceDirectory, ['quest' => "25205,2,client,3.4.5.63697\n"]);
    }, 422, 'report_outdated'],
    'a running import' => [function (): void {
        askForReport($this);
        resolve(CurrentImport::class)->mark('job-1', now()->getTimestamp());
    }, 409, 'import_running'],
]);

test('an unreadable file of evidence is named', function (string $file): void {
    askForReport($this);
    $path = sprintf('%s/%s.csv', $this->evidenceDirectory, $file);
    File::delete($path);

    applyReclassification($this)
        ->assertUnprocessable()
        ->assertJson(['reason' => 'evidence_unreadable', 'file' => $path]);

    expect(reclassificationProp($this)['refusal'] ?? null)->toBe(['reason' => 'evidence_unreadable', 'file' => $path]);
    expectNothingReclassified();
})->with(['blizzard/quest', 'att/recipe', 'blizzard/recipe_tier', 'blizzard/mount']);

test('a busy catalogue is refused', function (): void {
    askForReport($this);
    DB::connection()->beforeExecuting(function (string $query): void {
        if (str_starts_with($query, 'LOCK TABLE')) {
            DB::unprepared('DO $$ BEGIN RAISE lock_not_available; END $$');
        }
    });

    applyReclassification($this)->assertConflict()->assertJson(['reason' => 'busy']);

    expectNothingReclassified();
});

test('the refusals are announced in the order they are checked', function (): void {
    File::delete($this->evidenceDirectory.'/att/quest.csv');
    resolve(CurrentImport::class)->mark('job-1', now()->getTimestamp());

    expect(reclassificationProp($this)['refusal']['reason'] ?? null)->toBe('import_running')
        ->and(applyReclassification($this)->json('reason'))->toBe('import_running');

    resolve(CurrentImport::class)->clear();

    expect(reclassificationProp($this)['refusal']['reason'] ?? null)->toBe('evidence_unreadable')
        ->and(applyReclassification($this)->json('reason'))->toBe('evidence_unreadable');
});

test('the summary tells the last reclassification, and the other views do not compute it', function (): void {
    askForReport($this);

    expect(reclassificationProp($this))->toBe(['refusal' => null, 'importRunning' => false, 'latest' => null, 'canUndo' => false, 'reportStale' => false]);

    $this->travelTo('2027-01-02 10:12:00');
    $id = applyReclassification($this)->json('id');

    expect(reclassificationProp($this))->toBe([
        'refusal' => null,
        'importRunning' => false,
        'latest' => ['id' => $id, 'createdAt' => '2027-01-02T10:12:00+00:00', 'elements' => 4, 'undoneAt' => null],
        'canUndo' => true,
        'reportStale' => true,
    ])
        ->and(reclassificationProp($this, '?view=changes'))->toBeNull()
        ->and(reclassificationProp($this, '?view=draenor-legion'))->toBeNull();

    ExpansionReclassification::query()->whereKey($id)->update(['undone_at' => '2027-01-02 10:20:00']);

    expect(reclassificationProp($this))->toMatchArray(['canUndo' => false])
        ->and(reclassificationProp($this)['latest']['undoneAt'] ?? null)->toBe('2027-01-02T10:20:00+00:00');
});

test('the last reclassification stays shown once its report is gone', function (): void {
    askForReport($this);
    applyReclassification($this);
    ExpansionReport::query()->delete();

    expect(reclassificationProp($this))->toMatchArray(['refusal' => ['reason' => 'report_missing', 'file' => null], 'canUndo' => true])
        ->and(ExpansionReclassification::query()->firstOrFail()->report_id)->toBeNull();
});

test('the counters and the sitemap of the database follow at once', function (): void {
    archiveSuccessfulImport();

    foreach (range(201, 205) as $id) {
        WowQuest::factory()->create(['id' => $id, 'expansion_id' => 7]);
    }

    writeTestEvidence($this->evidenceDirectory, ['quest' => implode('', array_map(fn (int $id): string => $id.",3,client,4.4.2.60895\n", range(201, 205)))]);
    askForReport($this);
    $quests = fn (): array => array_column($this->get('/base-de-donnees/quetes')->assertOk()->inertiaProps('subCategories')['quests'], 'count', 'slug');
    $sitemap = fn (): string => $this->get('/sitemap-database.xml')->assertOk()->getContent();

    expect($quests())->toMatchArray(['battle-for-azeroth' => 5])->not->toHaveKey('cataclysm')
        ->and($sitemap())->toContain('/quetes/battle-for-azeroth')->not->toContain('/quetes/cataclysm');

    $id = applyReclassification($this)->assertCreated()->json('id');

    expect($quests())->toMatchArray(['cataclysm' => 5])->not->toHaveKey('battle-for-azeroth')
        ->and($sitemap())->toContain('/quetes/cataclysm')->not->toContain('/quetes/battle-for-azeroth');

    undoFromThePanel($this, $id)->assertOk();

    expect($quests())->toMatchArray(['battle-for-azeroth' => 5])->not->toHaveKey('cataclysm')
        ->and($sitemap())->toContain('/quetes/battle-for-azeroth')->not->toContain('/quetes/cataclysm');
});

test('only the administrator reclassifies', function (?string $bnetUserId): void {
    askForReport($this);
    $session = $bnetUserId === null ? ['bnet_user_id' => null, 'is_admin' => false] : [...playerSession($bnetUserId), 'is_admin' => false];

    $this->withSession($session)->postJson('/api/admin/expansion-reclassifications')
        ->assertForbidden()
        ->assertExactJson(['error' => 'Forbidden']);

    expectNothingReclassified();
})->with(['anonymous' => [null], 'a player' => ['42']]);

test('a reclassification leaves the trace of who applied it', function (): void {
    askForReport($this);
    $id = applyReclassification($this)->json('id');

    expect(array_slice(auditTrail(), 1))->toBe([[
        'message' => 'Expansion reclassification applied from the admin panel',
        'context' => [
            'reclassificationId' => $id,
            'elements' => 4,
            'fingerprint' => ExpansionReport::query()->firstOrFail()->evidence_fingerprint,
            'actor' => '12345',
        ],
    ]]);
});

test('the administrator undoes the last reclassification, once', function (): void {
    askForReport($this);
    $this->travelTo('2027-01-02 10:12:00');
    $id = applyReclassification($this)->json('id');
    $this->travelTo('2027-01-02 10:20:00');

    undoFromThePanel($this, $id)->assertOk()->assertExactJson(['id' => $id, 'elements' => 4]);

    expectNoOriginLeft();
    expect(reclassificationProp($this))->toBe([
        'refusal' => null,
        'importRunning' => false,
        'latest' => ['id' => $id, 'createdAt' => '2027-01-02T10:12:00+00:00', 'elements' => 4, 'undoneAt' => '2027-01-02T10:20:00+00:00'],
        'canUndo' => false,
        'reportStale' => false,
    ])->and(array_last(auditTrail()))->toBe([
        'message' => 'Expansion reclassification undone from the admin panel',
        'context' => ['reclassificationId' => $id, 'elements' => 4, 'actor' => '12345'],
    ]);

    undoFromThePanel($this, $id)->assertConflict()->assertJson(['reason' => 'not_undoable'])->assertJsonMissingPath('file');
});

test('an undo is refused during an import, while the page still offers it', function (): void {
    askForReport($this);
    $id = applyReclassification($this)->json('id');
    resolve(CurrentImport::class)->mark('job-1', now()->getTimestamp());

    undoFromThePanel($this, $id)->assertConflict()->assertJson(['reason' => 'import_running']);

    expect(reclassificationProp($this))->toMatchArray(['importRunning' => true, 'canUndo' => true])
        ->and(WowQuest::query()->findOrFail(25205)->expansion_id)->toBe(3);
});

test('an identifier that cannot exist is not found', function (string $id): void {
    undoFromThePanel($this, $id)->assertNotFound();
})->with(['letters' => ['last'], 'too long' => ['99999999999999999999']]);

test('only the administrator undoes', function (?string $bnetUserId): void {
    askForReport($this);
    $id = applyReclassification($this)->json('id');
    $session = $bnetUserId === null ? ['bnet_user_id' => null, 'is_admin' => false] : [...playerSession($bnetUserId), 'is_admin' => false];

    $this->withSession($session)->postJson(sprintf('/api/admin/expansion-reclassifications/%d/undo', $id))
        ->assertForbidden()
        ->assertExactJson(['error' => 'Forbidden']);

    expect(WowQuest::query()->findOrFail(25205)->expansion_id)->toBe(3)
        ->and(ExpansionReclassification::query()->findOrFail($id)->undone_at)->toBeNull();
})->with(['anonymous' => [null], 'a player' => ['42']]);

test('the report is stale once the catalogue is no longer the one it read', function (array $steps, bool $isStale): void {
    $last = null;
    $actions = [
        'report' => fn (): TestResponse => askForReport($this),
        'apply' => function () use (&$last): void {
            $last = applyReclassification($this)->assertCreated()->json('id');
        },
        'undo' => function () use (&$last): void {
            undoFromThePanel($this, $last)->assertOk();
        },
        'new evidence' => function (): void {
            writeTestEvidence($this->evidenceDirectory, ['quest' => "25205,2,client,3.4.5.63697\n"]);
        },
    ];

    foreach ($steps as $step) {
        $this->travel(1)->minutes();
        $actions[$step]();
    }

    expect(reclassificationProp($this)['reportStale'] ?? null)->toBe($isStale);
})->with([
    'no report' => [[], false],
    'nothing applied' => [['report'], false],
    'applied since' => [['report', 'apply'], true],
    'applied before' => [['report', 'apply', 'report'], false],
    'applied and undone since' => [['report', 'apply', 'undo'], false],
    'made before the undo' => [['report', 'apply', 'report', 'undo'], true],
    'made after the undo' => [['report', 'apply', 'undo', 'report'], false],
    'made before an earlier undo' => [['report', 'apply', 'report', 'undo', 'apply', 'undo'], true],
    'made before the first of two, the second undone' => [['report', 'apply', 'new evidence', 'report', 'apply', 'undo'], false],
]);

test('a report from before two reclassifications stays stale when only the second is undone', function (): void {
    askForReport($this);
    $this->travel(1)->minutes();
    applyReclassification($this);
    ExpansionReclassification::query()->create(['evidence_fingerprint' => str_repeat('0', 64), 'elements' => 1])
        ->forceFill(['undone_at' => now()->addMinute()])->save();

    expect(reclassificationProp($this))->toMatchArray(['canUndo' => false, 'reportStale' => true]);
});
