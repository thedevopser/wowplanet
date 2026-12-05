<?php

declare(strict_types=1);

use App\Application\DTOs\AppearanceImportProgress;
use App\Application\Import\ImportControl;
use App\Application\Import\ImportLog;
use App\Application\Import\ImportSignal;
use App\Application\Import\ImportStage;
use App\Application\Import\ImportStageRunner;
use App\Application\Import\ImportStep;
use App\Application\Import\ImportStepStatus;
use App\Application\Import\ImportWaitReason;
use App\Application\Import\RowTally;
use App\Domain\ValueObjects\TaleboundRewardKind;
use App\Infrastructure\Blizzard\BlizzardBatchImporter;
use App\Infrastructure\Blizzard\HourlyBudgetGuard;
use App\Infrastructure\Reference\FactionReference;
use App\Infrastructure\Reference\ReferenceMaps;
use App\Infrastructure\Taxonomy\CollectionTaxonomySnapshot;
use App\Infrastructure\Taxonomy\TaxonomyEntry;
use App\Models\WowCollectionTaxonomy;
use App\Models\WowMount;
use App\Models\WowTaleboundReward;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->importerMock = $this->mock(BlizzardBatchImporter::class);
    $this->referenceMapsMock = $this->mock(ReferenceMaps::class);
    $this->factionReferenceMock = $this->mock(FactionReference::class);

    $this->referenceMapsMock->shouldReceive('questExpansions')->andReturn([])->byDefault();
    $this->referenceMapsMock->shouldReceive('questFactions')->andReturn([])->byDefault();
    $this->referenceMapsMock->shouldReceive('zoneFactions')->andReturn([])->byDefault();
    $this->referenceMapsMock->shouldReceive('recipeFactions')->andReturn([])->byDefault();
    $this->referenceMapsMock->shouldReceive('recipeSpells')->andReturn([])->byDefault();
    $this->factionReferenceMock->shouldReceive('factions')->andReturn([])->byDefault();

    seedCollectionTaxonomy();
});

function runStage(ImportStage $importStage, bool $full = false, ?int $limit = null, bool $force = false): ImportStep
{
    return resolve(ImportStageRunner::class)->run('job-1', ImportStep::pending($importStage), $full, $force, $limit)->step;
}

test('a stage runs its importer and comes back complete', function (): void {
    $this->importerMock->shouldReceive('importPets')->once();

    expect(runStage(ImportStage::Pets)->status)->toBe(ImportStepStatus::Completed);
});

test('a stage reports the rows its importer wrote', function (): void {
    $this->importerMock->shouldReceive('importMounts')->once()->andReturnUsing(function (): void {
        WowMount::query()->upsert(
            [['id' => 1, 'name_fr' => 'Cheval', 'is_active' => true], ['id' => 2, 'name_fr' => 'Griffon', 'is_active' => true]],
            uniqueBy: ['id'],
            update: ['name_fr'],
        );
    });

    $importStep = runStage(ImportStage::Mounts);

    expect($importStep->rows->created)->toBe(2)
        ->and($importStep->rows->updated)->toBe(0)
        ->and($importStep->rows->deleted)->toBe(0);
});

test('a stage reports the API calls it consumed', function (): void {
    $this->importerMock->shouldReceive('importPets')->once()->andReturnUsing(function (): void {
        resolve(HourlyBudgetGuard::class)->consume(12);
    });

    expect(runStage(ImportStage::Pets)->apiCalls)->toBe(12);
});

test('the quest stage feeds the importer with the reference maps', function (): void {
    $this->referenceMapsMock->shouldReceive('questExpansions')->once()->andReturn([1 => 9]);
    $this->importerMock->shouldReceive('importQuests')
        ->once()
        ->withArgs(fn (array $areas, array $questExpansions): bool => $questExpansions === [1 => 9]);
    $this->importerMock->shouldReceive('tagMirrorQuestFactions')->once();

    expect(runStage(ImportStage::Quests)->status)->toBe(ImportStepStatus::Completed);
});

test('the quest stage tags the mirrored quests with the reputation map from the socle', function (): void {
    $this->factionReferenceMock->shouldReceive('factions')->andReturn([1000 => 'Alliance', 1001 => 'Horde']);
    $this->importerMock->shouldReceive('importQuests')->once();
    $this->importerMock->shouldReceive('tagMirrorQuestFactions')
        ->once()
        ->with([1000 => 'Alliance', 1001 => 'Horde'], false);

    expect(runStage(ImportStage::Quests)->status)->toBe(ImportStepStatus::Completed);
});

test('a forced quest stage has the mirrored quests already judged examined again', function (): void {
    $this->importerMock->shouldReceive('importQuests')->once();
    $this->importerMock->shouldReceive('tagMirrorQuestFactions')->once()->with([], true);

    expect(runStage(ImportStage::Quests, force: true)->status)->toBe(ImportStepStatus::Completed);
});

test('the profession stage tags the mirrored recipes', function (): void {
    $this->importerMock->shouldReceive('importProfessions')->once();
    $this->importerMock->shouldReceive('tagMirrorRecipeFactions')->once();

    expect(runStage(ImportStage::Professions)->status)->toBe(ImportStepStatus::Completed);
});

test('the profession stage hands the recipe spells of the socle to the importer', function (): void {
    $this->referenceMapsMock->shouldReceive('recipeFactions')->andReturn([5001 => 'Alliance']);
    $this->referenceMapsMock->shouldReceive('recipeSpells')->andReturn([5001 => 9001]);
    $this->importerMock->shouldReceive('importProfessions')->once()->with([5001 => 'Alliance'], [5001 => 9001]);
    $this->importerMock->shouldReceive('tagMirrorRecipeFactions')->once();

    expect(runStage(ImportStage::Professions)->status)->toBe(ImportStepStatus::Completed);
});

test('the reference stage runs the socle sync command', function (): void {
    Artisan::shouldReceive('call')->once()->with('app:wow-reference-sync', [])->andReturn(0);
    Artisan::shouldReceive('output')->andReturn('Socle de référence — build 12.1.0.69587');

    expect(runStage(ImportStage::Reference)->status)->toBe(ImportStepStatus::Completed);
});

test('a socle sync that fails fails its stage with what the command said', function (): void {
    Artisan::shouldReceive('call')->once()->andReturn(1);
    Artisan::shouldReceive('output')->andReturn('Téléchargement de Mount.db2 impossible.');

    $importStep = runStage(ImportStage::Reference);

    expect($importStep->status)->toBe(ImportStepStatus::Failed)
        ->and($importStep->error)->toContain('Mount.db2');
});

test('a stage that throws is reported failed instead of bringing the import down', function (): void {
    $this->importerMock->shouldReceive('importDecor')->once()->andThrow(new RuntimeException('decor index unavailable'));

    $importStep = runStage(ImportStage::Decor);

    expect($importStep->status)->toBe(ImportStepStatus::Failed)
        ->and($importStep->error)->toBe('decor index unavailable');
});

test('the wardrobe stage keeps its offset while windows remain', function (): void {
    $this->importerMock->shouldReceive('importAppearanceChunk')
        ->once()
        ->andReturn(new AppearanceImportProgress(done: false, offset: 143, total: 572, secondsUntilBudget: 0));

    $importStep = runStage(ImportStage::Appearances);

    expect($importStep->status)->toBe(ImportStepStatus::Running)
        ->and($importStep->offset)->toBe(143)
        ->and($importStep->total)->toBe(572);
});

test('the wardrobe stage completes when its last window is swept', function (): void {
    $this->importerMock->shouldReceive('importAppearanceChunk')
        ->once()
        ->andReturn(new AppearanceImportProgress(done: true, offset: 572, total: 572, secondsUntilBudget: 0));

    expect(runStage(ImportStage::Appearances)->status)->toBe(ImportStepStatus::Completed);
});

test('a wardrobe pass stopped by the hourly ceiling says so and for how long', function (): void {
    $this->importerMock->shouldReceive('importAppearanceChunk')
        ->once()
        ->andReturn(new AppearanceImportProgress(done: false, offset: 143, total: 572, secondsUntilBudget: 240));

    $importStageResult = resolve(ImportStageRunner::class)->run('job-1', ImportStep::pending(ImportStage::Appearances), false, false, null);

    expect($importStageResult->wait?->reason)->toBe(ImportWaitReason::HourlyBudget)
        ->and($importStageResult->wait->seconds)->toBe(240);
});

test('a stage that runs to its end waits on nothing', function (): void {
    $this->importerMock->shouldReceive('importPets')->once();

    expect(resolve(ImportStageRunner::class)->run('job-1', ImportStep::pending(ImportStage::Pets), false, false, null)->wait)->toBeNull();
});

test('the wardrobe pass resumes from the offset of the step it is given', function (): void {
    $this->importerMock->shouldReceive('importAppearanceChunk')
        ->once()
        ->withArgs(fn (bool $full, int $offset): bool => $full && $offset === 143)
        ->andReturn(new AppearanceImportProgress(done: true, offset: 572, total: 572, secondsUntilBudget: 0));

    $importStep = ImportStep::pending(ImportStage::Appearances)
        ->advanced(RowTally::none(), 0, 0, offset: 143, total: 572);

    resolve(ImportStageRunner::class)->run('job-1', $importStep, full: true, force: false, limit: null);
});

test('the wardrobe pass is given a way to stop, which says yes once the panel asked', function (): void {
    resolve(ImportControl::class)->request('job-1', ImportSignal::Cancel, '12345', now()->getTimestamp());

    $this->importerMock->shouldReceive('importAppearanceChunk')
        ->once()
        ->withArgs(fn (bool $full, int $offset, int $timeBox, ?int $limit, Closure $stopRequested): bool => $stopRequested())
        ->andReturn(new AppearanceImportProgress(done: false, offset: 0, total: 572, secondsUntilBudget: 0));

    resolve(ImportStageRunner::class)->run('job-1', ImportStep::pending(ImportStage::Appearances), false, false, null);
});

test('an import nobody has touched sweeps on, its stop saying no', function (): void {
    $this->importerMock->shouldReceive('importAppearanceChunk')
        ->once()
        ->withArgs(fn (bool $full, int $offset, int $timeBox, ?int $limit, Closure $stopRequested): bool => ! $stopRequested())
        ->andReturn(new AppearanceImportProgress(done: true, offset: 572, total: 572, secondsUntilBudget: 0));

    resolve(ImportStageRunner::class)->run('job-1', ImportStep::pending(ImportStage::Appearances), false, false, null);
});

test('an order aimed at another import does not stop this one', function (): void {
    resolve(ImportControl::class)->request('job-2', ImportSignal::Cancel, '12345', now()->getTimestamp());

    $this->importerMock->shouldReceive('importAppearanceChunk')
        ->once()
        ->withArgs(fn (bool $full, int $offset, int $timeBox, ?int $limit, Closure $stopRequested): bool => ! $stopRequested())
        ->andReturn(new AppearanceImportProgress(done: true, offset: 572, total: 572, secondsUntilBudget: 0));

    resolve(ImportStageRunner::class)->run('job-1', ImportStep::pending(ImportStage::Appearances), false, false, null);
});

test('a collection stage merges the versioned snapshot into the base before importing', function (): void {
    writeTestTaxonomySnapshot(['mount' => [7 => new TaxonomyEntry('Racial', 'Human')]]);
    $this->importerMock->shouldReceive('importMounts')->once()->andReturnUsing(function (): void {
        expect(WowCollectionTaxonomy::query()->where('entity', 'mount')->where('entry_id', 7)->value('category'))->toBe('Racial');
    });

    expect(runStage(ImportStage::Mounts)->status)->toBe(ImportStepStatus::Completed);
});

test('the merge never rewrites what the base already holds', function (): void {
    WowCollectionTaxonomy::query()->create(['entity' => 'pet', 'entry_id' => 7, 'category' => 'Arbitré en prod', 'source' => 'Vendor', 'obtainable' => true]);
    writeTestTaxonomySnapshot(['pet' => [7 => new TaxonomyEntry('Ancien rangement', 'Drop')]]);
    $this->importerMock->shouldReceive('importPets')->once();

    runStage(ImportStage::Pets);

    expect(WowCollectionTaxonomy::query()->where('entity', 'pet')->where('entry_id', 7)->value('category'))->toBe('Arbitré en prod');
});

test('a collection stage refuses to import against an empty taxonomy, rather than stripping the catalogue', function (): void {
    File::delete(resolve(CollectionTaxonomySnapshot::class)->path());
    $this->importerMock->shouldNotReceive('importDecor');

    $importStep = runStage(ImportStage::Decor);

    expect($importStep->status)->toBe(ImportStepStatus::Failed)
        ->and($importStep->error)->toBe("Taxonomie des décorations vide : import refusé pour ne pas effacer le rangement du catalogue. Rechargez l'instantané depuis /admin/taxonomy.");
});

test('a missing snapshot does not stop a collection whose taxonomy is already in the base', function (): void {
    File::delete(resolve(CollectionTaxonomySnapshot::class)->path());
    WowCollectionTaxonomy::query()->create(['entity' => 'mount', 'entry_id' => 7, 'category' => 'Racial', 'source' => 'Human', 'obtainable' => true]);
    $this->importerMock->shouldReceive('importMounts')->once();

    expect(runStage(ImportStage::Mounts)->status)->toBe(ImportStepStatus::Completed);
});

test('the taxonomy rows the merge adds are not counted as catalogue rows', function (): void {
    writeTestTaxonomySnapshot(['mount' => [7 => new TaxonomyEntry('Racial', 'Human'), 8 => new TaxonomyEntry('Racial', 'Orc')]]);
    $this->importerMock->shouldReceive('importMounts')->once();

    expect(runStage(ImportStage::Mounts)->rows->created)->toBe(0);
});

test('the journal says how many curated entries the merge brought in', function (): void {
    writeTestTaxonomySnapshot(['mount' => [7 => new TaxonomyEntry('Racial', 'Human'), 8 => new TaxonomyEntry('Racial', 'Orc')]]);
    $this->importerMock->shouldReceive('importMounts')->once();

    runStage(ImportStage::Mounts);

    expect(implode(PHP_EOL, resolve(ImportLog::class)->since('job-1', 0)->lines))
        ->toContain("Montures — 2 entrées de taxonomie chargées depuis l'instantané versionné.");
});

test('a merge that brings nothing new stays out of the journal', function (): void {
    $this->importerMock->shouldReceive('importPets')->twice();

    runStage(ImportStage::Pets);
    $lines = resolve(ImportLog::class)->since('job-1', 0)->lines;
    runStage(ImportStage::Pets);

    expect(resolve(ImportLog::class)->since('job-1', 0)->lines)->toBe($lines);
});

test('the Talebound stage runs its importer and sums up what the catalogue holds by kind', function (): void {
    $this->importerMock->shouldReceive('importTitles')->once()->with(false);
    $this->importerMock->shouldReceive('importTalebound')->once()->andReturnUsing(function (): void {
        WowTaleboundReward::query()->create(['kind' => TaleboundRewardKind::Mount, 'blizzard_id' => 3000, 'name_fr' => 'Livre']);
        WowTaleboundReward::query()->create(['kind' => TaleboundRewardKind::Mount, 'blizzard_id' => 3134, 'name_fr' => 'Broyeur']);
        WowTaleboundReward::query()->create(['kind' => TaleboundRewardKind::Title, 'blizzard_id' => 813, 'name_fr' => 'l’oreille attentive']);
        WowTaleboundReward::query()->create(['kind' => TaleboundRewardKind::Title, 'blizzard_id' => 814, 'name_fr' => 'de la Flamme sacrée']);
        WowTaleboundReward::query()->create(['kind' => TaleboundRewardKind::Pet, 'blizzard_id' => 5171, 'name_fr' => 'Zyg’ee']);
        WowTaleboundReward::query()->create(['kind' => TaleboundRewardKind::Toy, 'blizzard_id' => 1793, 'name_fr' => 'Pierre de foyer']);
    });

    $importStep = runStage(ImportStage::Talebound);

    expect($importStep->status)->toBe(ImportStepStatus::Completed)
        ->and($importStep->rows->created)->toBe(6)
        ->and($importStep->summary)->toBe('2 montures · 1 mascotte · 1 jouet · 2 titres');
});

test('the Talebound summary flags a kind the catalogue holds none of', function (): void {
    $this->importerMock->shouldReceive('importTitles')->once();
    $this->importerMock->shouldReceive('importTalebound')->once()->andReturnUsing(function (): void {
        WowTaleboundReward::query()->create(['kind' => TaleboundRewardKind::Mount, 'blizzard_id' => 3000, 'name_fr' => 'Livre']);
    });

    expect(runStage(ImportStage::Talebound)->summary)->toBe('1 monture · aucune mascotte · aucun jouet · aucun titre');
});

test('the Talebound stage refreshes the title catalogue before reading the Talebound titles out of it', function (): void {
    $order = [];
    $this->importerMock->shouldReceive('importTitles')->once()->andReturnUsing(function () use (&$order): void {
        $order[] = 'titles';
    });
    $this->importerMock->shouldReceive('importTalebound')->once()->andReturnUsing(function () use (&$order): void {
        $order[] = 'talebound';
    });

    runStage(ImportStage::Talebound);

    expect($order)->toBe(['titles', 'talebound']);
});

test('a forced Talebound stage examines every title again', function (): void {
    $this->importerMock->shouldReceive('importTitles')->once()->with(true);
    $this->importerMock->shouldReceive('importTalebound')->once();

    runStage(ImportStage::Talebound, force: true);
});

test('only the socle and the Talebound stages sum up what they did', function (): void {
    $this->importerMock->shouldReceive('importPets')->once();

    expect(runStage(ImportStage::Pets)->summary)->toBeNull();
});
