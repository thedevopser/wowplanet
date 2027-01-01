<?php

declare(strict_types=1);

use App\Application\Expansion\ElementClassifier;
use App\Application\Import\ImportStage;
use App\Application\Import\ImportStageRunner;
use App\Application\Import\ImportStep;
use App\Application\Import\ImportStepStatus;
use App\Domain\ValueObjects\ClassifiedType;
use App\Infrastructure\Blizzard\BlizzardApiClient;
use App\Infrastructure\Expansion\ExpansionEvidenceStore;
use App\Models\WowAchievement;
use App\Models\WowProfession;
use App\Models\WowQuest;
use App\Models\WowRecipe;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

const IMPORTED_ID = 100;

const KEPT_ORIGIN = [
    'origin_source' => 'blizzard', 'origin_method' => 'client', 'origin_version' => '1.14.4.51829',
    'origin_patch' => null, 'origin_tier_id' => null, 'origin_arrival' => null,
];

const NO_ORIGIN = [
    'origin_source' => null, 'origin_method' => null, 'origin_version' => null,
    'origin_patch' => null, 'origin_tier_id' => null, 'origin_arrival' => null,
];

const UNPROVED_ORIGIN = [...NO_ORIGIN, 'origin_source' => 'none'];

beforeEach(function (): void {
    Sleep::fake();
    $this->evidenceDirectory = useTestExpansionEvidence();
    writeTestEvidence($this->evidenceDirectory, []);
});

afterEach(function (): void {
    removeDirectory($this->evidenceDirectory);
});

/**
 * Blizzard serves the elements in a zone, a category and a tier whose names all speak of an
 * expansion.
 *
 * @param  array<int, string>  $others  Names by identifier, served after the element of the tests
 */
function blizzardServing(string $name, array $others = []): void
{
    $elements = [['id' => IMPORTED_ID, 'name' => $name]];
    foreach ($others as $id => $otherName) {
        $elements[] = ['id' => $id, 'name' => $otherName];
    }

    $answers = [
        'data/wow/quest/area/index' => ['areas' => [['id' => 10, 'name' => 'Nagrand']]],
        'data/wow/quest/area/10' => ['area' => ['name' => 'Nagrand'], 'quests' => $elements],
        'data/wow/achievement-category/index' => ['categories' => [['id' => 96, 'name' => 'Quêtes'], ['id' => 15547, 'name' => 'Midnight']]],
        'data/wow/achievement-category/96' => ['id' => 96, 'name' => 'Quêtes'],
        'data/wow/achievement-category/15547' => ['id' => 15547, 'name' => 'Midnight', 'parent_category' => ['id' => 96, 'name' => 'Quêtes'], 'achievements' => $elements],
        'data/wow/achievement/index' => ['achievements' => []],
        'data/wow/profession/index' => ['professions' => [['id' => 164, 'name' => 'Forge']]],
        'data/wow/profession/164' => ['id' => 164, 'name' => 'Forge', 'type' => ['type' => 'PRIMARY'], 'skill_tiers' => [['id' => 2820, 'name' => 'Forge de Khaz Algar']]],
        'data/wow/profession/164/skill-tier/2820' => ['id' => 2820, 'maximum_skill_level' => 100, 'categories' => [['name' => 'Armures', 'recipes' => $elements]]],
    ];

    foreach ($elements as $element) {
        $answers['data/wow/achievement/'.$element['id']] = ['id' => $element['id'], 'points' => 10];
    }

    $mock = Mockery::mock(BlizzardApiClient::class);
    app()->instance(BlizzardApiClient::class, $mock);

    $mock->shouldReceive('get')->andReturnUsing(static fn (string $endpoint): array => $answers[$endpoint]);
    $mock->shouldReceive('getAsync')->andReturnUsing(static fn (string $endpoint): PromiseInterface => Create::promiseFor(
        new Response(200, [], (string) json_encode($answers[$endpoint] ?? ['results' => []])),
    ));
}

function importStage(ImportStage $importStage): ImportStep
{
    return resolve(ImportStageRunner::class)->run('job-1', ImportStep::pending($importStage), full: true, force: true, limit: null)->step;
}

/**
 * @param  class-string<WowQuest|WowAchievement|WowRecipe>  $model
 * @param  array<string, int|string|null>  $origin
 */
function storedElement(string $model, int $expansion, array $origin, bool $isActive = true): void
{
    WowProfession::factory()->create(['id' => 164, 'name_fr' => 'Forge', 'type' => 'primary']);
    $model::factory()->create([
        'id' => IMPORTED_ID,
        'name_fr' => 'Ancien nom',
        'is_active' => $isActive,
        ...($model === WowRecipe::class ? ['profession_id' => 164] : []),
    ]);

    DB::table(new $model()->getTable())->where('id', IMPORTED_ID)->update(['expansion_id' => $expansion, ...$origin]);
}

/**
 * @param  class-string<WowQuest|WowAchievement|WowRecipe>  $model
 * @return array<string, int|string|bool|null>
 */
function importedElement(string $model): array
{
    return $model::query()->findOrFail(IMPORTED_ID)->only(['name_fr', 'is_active', 'expansion_id', ...array_keys(NO_ORIGIN)]);
}

/**
 * The evidence of the element, an expansion later than the one the tests store.
 *
 * @return array<string, string>
 */
function cataclysmEvidence(): array
{
    $client = IMPORTED_ID.",3,client,4.4.2.60895\n";

    return ['quest' => $client, 'achievement' => $client, 'recipe' => $client, 'recipe_tier' => IMPORTED_ID.",2437,3\n"];
}

/**
 * What the rule says of the element, with the evidence of the test.
 *
 * @return array<string, int|string|null>
 */
function ruleFor(ClassifiedType $classifiedType): array
{
    return resolve(ElementClassifier::class)
        ->classify($classifiedType, IMPORTED_ID, resolve(ExpansionEvidenceStore::class)->load()->evidence)
        ->columns();
}

dataset('imported types', [
    'quest' => [ImportStage::Quests, WowQuest::class, ClassifiedType::Quest],
    'achievement' => [ImportStage::Achievements, WowAchievement::class, ClassifiedType::Achievement],
    'recipe' => [ImportStage::Professions, WowRecipe::class, ClassifiedType::Recipe],
]);

dataset('kept origins', [
    'the former ranking' => [NO_ORIGIN],
    'a reclassification' => [KEPT_ORIGIN],
]);

test('an active element keeps its expansion and its origin while the rest follows Blizzard', function (ImportStage $importStage, string $model, ClassifiedType $classifiedType, array $origin): void {
    writeTestEvidence($this->evidenceDirectory, cataclysmEvidence());
    storedElement($model, 7, $origin);
    blizzardServing('Nouveau nom');

    expect(importStage($importStage)->status)->toBe(ImportStepStatus::Completed)
        ->and(importedElement($model))->toBe(['name_fr' => 'Nouveau nom', 'is_active' => true, 'expansion_id' => 7, ...$origin]);
})->with('imported types')->with('kept origins');

test('a reclassification applied between the reading and the writing of an element is not overwritten', function (ImportStage $importStage, string $model): void {
    storedElement($model, 7, NO_ORIGIN);
    blizzardServing('Nouveau nom');
    $table = new $model()->getTable();
    $isReclassified = false;
    DB::listen(function (QueryExecuted $queryExecuted) use ($table, &$isReclassified): void {
        if (! $isReclassified && str_starts_with($queryExecuted->sql, 'select * from "'.$table.'"')) {
            $isReclassified = true;
            DB::table($table)->update(['expansion_id' => 0, ...KEPT_ORIGIN]);
        }
    });

    importStage($importStage);

    expect($isReclassified)->toBeTrue()
        ->and(importedElement($model))->toBe(['name_fr' => 'Nouveau nom', 'is_active' => true, 'expansion_id' => 0, ...KEPT_ORIGIN]);
})->with('imported types');

test('a kept element nothing else changes on is not counted as updated', function (ImportStage $importStage, string $model, ClassifiedType $classifiedType): void {
    writeTestEvidence($this->evidenceDirectory, cataclysmEvidence());
    $this->travelTo('2027-01-01 10:00:00');
    blizzardServing('Nom');
    importStage($importStage);
    DB::table(new $model()->getTable())->update(['expansion_id' => 7, ...KEPT_ORIGIN]);
    $this->travelTo('2027-01-01 11:00:00');

    $importStep = importStage($importStage);

    expect($importStep->rows->updated)->toBe(0)
        ->and($importStep->rows->created)->toBe(0)
        ->and(importedElement($model)['expansion_id'])->toBe(7);
})->with('imported types');

test('a new element is classified by the rule of the report, without any report', function (ImportStage $importStage, string $model, ClassifiedType $classifiedType): void {
    writeTestEvidence($this->evidenceDirectory, cataclysmEvidence());
    blizzardServing('Nouveauté');

    importStage($importStage);

    expect(DB::table('expansion_reports')->count())->toBe(0)
        ->and(importedElement($model))->toBe(['name_fr' => 'Nouveauté', 'is_active' => true, ...ruleFor($classifiedType)])
        ->and(importedElement($model)['expansion_id'])->toBe(3);
})->with('imported types');

test('a new element records the client that dates it', function (ImportStage $importStage, string $model): void {
    writeTestEvidence($this->evidenceDirectory, cataclysmEvidence());
    blizzardServing('Nouveauté');

    importStage($importStage);

    expect(importedElement($model))->toMatchArray([
        'expansion_id' => 3, ...NO_ORIGIN, 'origin_source' => 'blizzard', 'origin_method' => 'client', 'origin_version' => '4.4.2.60895',
    ]);
})->with([
    'quest' => [ImportStage::Quests, WowQuest::class],
    'achievement' => [ImportStage::Achievements, WowAchievement::class],
]);

test('a new element ATT alone dates records the patch', function (ImportStage $importStage, string $model, string $type): void {
    writeTestEvidence($this->evidenceDirectory, [], [$type => IMPORTED_ID.",40003,Zones\n"]);
    blizzardServing('Nouveauté');

    importStage($importStage);

    expect(importedElement($model))->toMatchArray([
        'expansion_id' => 3, ...NO_ORIGIN, 'origin_source' => 'att', 'origin_method' => 'oldest_patch', 'origin_patch' => 40003,
    ]);
})->with([
    'quest' => [ImportStage::Quests, WowQuest::class, 'quest'],
    'achievement' => [ImportStage::Achievements, WowAchievement::class, 'achievement'],
]);

test('a new recipe records its tier and its arrival', function (): void {
    writeTestEvidence($this->evidenceDirectory, [...cataclysmEvidence(), 'recipe_tier' => IMPORTED_ID.",2437,2\n"]);
    blizzardServing('Nouveauté');

    importStage(ImportStage::Professions);

    expect(importedElement(WowRecipe::class))->toMatchArray([
        'expansion_id' => 2, 'origin_source' => 'tier', 'origin_method' => 'client', 'origin_version' => '4.4.2.60895',
        'origin_patch' => null, 'origin_tier_id' => 2437, 'origin_arrival' => 3,
    ]);
});

test('a new recipe whose tier names no known expansion is left unclassified', function (string $tier, int $tierId): void {
    writeTestEvidence($this->evidenceDirectory, [...cataclysmEvidence(), 'recipe_tier' => IMPORTED_ID.','.$tier."\n"]);
    blizzardServing('Nouveauté');

    importStage(ImportStage::Professions);

    expect(importedElement(WowRecipe::class))->toMatchArray([
        'expansion_id' => 99, 'origin_source' => 'none', 'origin_tier_id' => $tierId, 'origin_arrival' => 3,
    ]);
})->with([
    'no tier' => ['0,', 0],
    'an unknown expansion' => ['2437,57', 2437],
]);

test('a new element no evidence dates is unclassified, whatever its zone, category or tier says', function (ImportStage $importStage, string $model): void {
    blizzardServing('Nouveauté');

    importStage($importStage);

    expect(importedElement($model))->toBe(['name_fr' => 'Nouveauté', 'is_active' => true, 'expansion_id' => 99, ...UNPROVED_ORIGIN]);
})->with('imported types');

test('an element that comes back is classified again', function (ImportStage $importStage, string $model, ClassifiedType $classifiedType, array $origin): void {
    writeTestEvidence($this->evidenceDirectory, cataclysmEvidence());
    storedElement($model, 7, $origin, isActive: false);
    blizzardServing('De retour');

    importStage($importStage);

    expect(importedElement($model))->toBe(['name_fr' => 'De retour', 'is_active' => true, ...ruleFor($classifiedType)]);
})->with('imported types')->with('kept origins');

test('an unproved element is classified once an evidence dates it, and counts as updated', function (ImportStage $importStage, string $model, ClassifiedType $classifiedType): void {
    $this->travelTo('2027-01-01 10:00:00');
    blizzardServing('Nom');
    importStage($importStage);

    writeTestEvidence($this->evidenceDirectory, cataclysmEvidence());
    $this->travelTo('2027-01-01 11:00:00');
    $importStep = importStage($importStage);

    expect($importStep->rows->updated)->toBe(1)
        ->and(importedElement($model))->toBe(['name_fr' => 'Nom', 'is_active' => true, ...ruleFor($classifiedType)]);
})->with('imported types');

test('an unproved element still without evidence is left as it stands', function (ImportStage $importStage, string $model): void {
    $this->travelTo('2027-01-01 10:00:00');
    storedElement($model, 99, UNPROVED_ORIGIN);
    blizzardServing('Nom');
    importStage($importStage);
    $this->travelTo('2027-01-01 11:00:00');

    expect(importStage($importStage)->rows->updated)->toBe(0)
        ->and(importedElement($model))->toBe(['name_fr' => 'Nom', 'is_active' => true, 'expansion_id' => 99, ...UNPROVED_ORIGIN]);
})->with('imported types');

test('kept, new and newly dated elements are all written in the same pass', function (ImportStage $importStage, string $model, ClassifiedType $classifiedType): void {
    blizzardServing('Ancien nom', [101 => 'Sans preuve']);
    importStage($importStage);
    DB::table(new $model()->getTable())->where('id', IMPORTED_ID)->update(['expansion_id' => 7, ...KEPT_ORIGIN]);

    $clients = "101,3,client,4.4.2.60895\n102,3,client,4.4.2.60895\n";
    writeTestEvidence($this->evidenceDirectory, ['quest' => $clients, 'achievement' => $clients, 'recipe' => $clients, 'recipe_tier' => "101,2437,3\n102,2437,3\n"]);
    blizzardServing('Nouveau nom', [101 => 'Datée', 102 => 'Nouveauté']);
    importStage($importStage);

    expect($model::query()->orderBy('id')->get()->map->only(['id', 'name_fr', 'expansion_id'])->all())->toBe([
        ['id' => IMPORTED_ID, 'name_fr' => 'Nouveau nom', 'expansion_id' => 7],
        ['id' => 101, 'name_fr' => 'Datée', 'expansion_id' => 3],
        ['id' => 102, 'name_fr' => 'Nouveauté', 'expansion_id' => 3],
    ]);
})->with('imported types');

test('the stage tells the elements it dated from those no evidence dates', function (ImportStage $importStage): void {
    writeTestEvidence($this->evidenceDirectory, cataclysmEvidence());
    blizzardServing('Datée', [101 => 'Sans preuve', 102 => 'Sans preuve non plus']);
    Log::spy();

    importStage($importStage);

    Log::shouldHaveReceived('info')->with('  Expansions: 1 dated by the evidence files, 2 left unclassified.')->once();
})->with('imported types');

test('a missing evidence file stops the stage before any call or write, and is named', function (ImportStage $importStage, string $model): void {
    storedElement($model, 7, NO_ORIGIN);
    File::delete($this->evidenceDirectory.'/att/quest.csv');
    $mock = Mockery::mock(BlizzardApiClient::class);
    app()->instance(BlizzardApiClient::class, $mock);
    $mock->shouldNotReceive('get');
    $mock->shouldNotReceive('getAsync');

    $importStep = importStage($importStage);

    expect($importStep->status)->toBe(ImportStepStatus::Failed)
        ->and($importStep->error)->toContain('att/quest.csv')
        ->and(importedElement($model))->toBe(['name_fr' => 'Ancien nom', 'is_active' => true, 'expansion_id' => 7, ...NO_ORIGIN]);
})->with('imported types');
