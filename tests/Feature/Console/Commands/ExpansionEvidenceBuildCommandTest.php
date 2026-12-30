<?php

declare(strict_types=1);

use App\Domain\ValueObjects\ClassifiedType;
use App\Infrastructure\Expansion\ExpansionEvidenceStore;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

const RETAIL_CLIENTS = ['7.3.5.25848', '8.0.1.26926', '9.0.1.35917'];

const CLASSIC_CLIENTS = ['1.14.4.51829', '2.5.6.71321', '3.4.5.63697', '4.4.2.60895'];

/**
 * What each client answers, by table. The Classic clients number mounts, pets, recipes and
 * appearances their own way: they are only asked for spells and items.
 */
const CLIENT_TABLES = [
    'QuestV2' => [
        '7.3.5.25848' => "ID,UniqueBitFlag\n1,0\n2,0\n3,0\n",
        '8.0.1.26926' => "ID,UniqueBitFlag\n1,0\n2,0\n3,0\n",
        '9.0.1.35917' => "ID,UniqueBitFlag\n1,0\n2,0\n3,0\n4,0\n",
        '1.14.4.51829' => "ID,UniqueBitFlag\n1,0\n",
        '2.5.6.71321' => "ID,UniqueBitFlag\n1,0\n",
        '3.4.5.63697' => "ID,UniqueBitFlag\n1,0\n",
        '4.4.2.60895' => "ID,UniqueBitFlag\n1,0\n2,0\n",
    ],
    'Achievement' => [
        '7.3.5.25848' => "Description_lang,ID,Category\n,6,92\n,7,15303\n,8,95\n,9,14822\n",
        '8.0.1.26926' => "Description_lang,ID,Category\n,6,92\n,7,15303\n,8,95\n,9,14822\n,10,15303\n",
        '9.0.1.35917' => "Description_lang,ID,Category\n\"Reach\nlevel 10.\",6,92\n,7,15303\n,8,95\n,9,14822\n,10,15303\n",
        '1.14.4.51829' => "Description_lang,ID,Category\n,6,92\n",
        '2.5.6.71321' => "Description_lang,ID,Category\n,6,92\n",
        '3.4.5.63697' => "Description_lang,ID,Category\n,6,92\n",
        '4.4.2.60895' => "Description_lang,ID,Category\n,6,92\n",
    ],
    'Achievement_Category' => [
        '9.0.1.35917' => "Name_lang,ID,Parent\nCharacter,92,-1\nDraenor,15220,-1\nGarrison,15303,15220\n\"Player vs. Player\",95,-1\n\"Lich King Raid\",14822,-1\n",
    ],
    'SkillLineAbility' => [
        '7.3.5.25848' => "ID,Spell\n100,3000\n101,3001\n",
        '8.0.1.26926' => "ID,Spell\n100,3000\n101,3001\n",
        '9.0.1.35917' => "ID,Spell,SkillupSkillLineID\n100,3000,2500\n101,3001,0\n102,3000,2501\n103,3000,2999\n",
    ],
    'SkillLine' => ['9.0.1.35917' => "ID,ParentTierIndex\n2500,5\n2501,4\n2502,0\n"],
    'Mount' => [
        '7.3.5.25848' => "ID,SourceSpellID\n6,458\n8,999\n",
        '8.0.1.26926' => "ID,SourceSpellID\n6,458\n8,999\n",
        '9.0.1.35917' => "ID,SourceSpellID\n6,458\n7,458\n8,999\n",
    ],
    'BattlePetSpecies' => [
        '7.3.5.25848' => "ID,SummonSpellID\n2,0\n39,4055\n",
        '8.0.1.26926' => "ID,SummonSpellID\n2,0\n39,4055\n",
        '9.0.1.35917' => "ID,SummonSpellID\n2,0\n39,4055\n",
    ],
    'SpellName' => [
        '1.14.4.51829' => "ID,Name_lang\n458,Horse\n",
        '2.5.6.71321' => "ID,Name_lang\n458,Horse\n4055,Squirrel\n",
        '3.4.5.63697' => "ID,Name_lang\n458,Horse\n4055,Squirrel\n3000,Helm\n",
        '4.4.2.60895' => "ID,Name_lang\n458,Horse\n4055,Squirrel\n3000,Helm\n",
    ],
    'ItemAppearance' => [
        '7.3.5.25848' => "ID\n50\n51\n52\n",
        '8.0.1.26926' => "ID\n50\n51\n52\n",
        '9.0.1.35917' => "ID\n50\n51\n52\n53\n",
    ],
    'ItemModifiedAppearance' => [
        '9.0.1.35917' => "ID,ItemID,ItemAppearanceID\n1,700,50\n2,701,50\n3,702,51\n4,703,52\n5,700,53\n",
        '1.14.4.51829' => "ID,ItemID\n1,1\n",
        '2.5.6.71321' => "ID,ItemID\n1,701\n",
        '3.4.5.63697' => "ID,ItemID\n1,700\n2,701\n",
        '4.4.2.60895' => "ID,ItemID\n1,700\n2,701\n",
    ],
    'ItemSparse' => ['9.0.1.35917' => "ID,ExpansionID\n700,2\n701,1\n702,6\n703,10\n"],
];

const BUILT_EVIDENCE = [
    'achievement' => "id,expansion,method,version\n6,2,client,3.4.5.63697\n7,5,category,9.0.1.35917\n8,,undecided,7.3.5.25848\n9,,undecided,7.3.5.25848\n10,7,client,8.0.1.26926\n",
    'appearance' => "id,expansion,method,version\n50,1,item,2.5.6.71321\n51,6,item_expansion,9.0.1.35917\n52,,undecided,7.3.5.25848\n53,8,client,9.0.1.35917\n",
    'mount' => "id,expansion,method,version\n6,0,spell,1.14.4.51829\n7,8,client,9.0.1.35917\n8,,undecided,7.3.5.25848\n",
    'pet' => "id,expansion,method,version\n2,,undecided,7.3.5.25848\n39,1,spell,2.5.6.71321\n",
    'quest' => "id,expansion,method,version\n1,0,client,1.14.4.51829\n2,3,client,4.4.2.60895\n3,,undecided,7.3.5.25848\n4,8,client,9.0.1.35917\n",
    'recipe' => "id,expansion,method,version\n100,2,spell,3.4.5.63697\n101,,undecided,7.3.5.25848\n102,8,client,9.0.1.35917\n103,8,client,9.0.1.35917\n",
    'recipe_tier' => "id,tier_id,expansion\n100,2500,1\n101,0,\n102,2501,0\n103,2999,\n",
];

beforeEach(function (): void {
    $this->evidenceDirectory = useTestExpansionEvidence();
    file_put_contents($this->evidenceDirectory.'/manifest.json', json_encode(['retail' => RETAIL_CLIENTS, 'classic' => CLASSIC_CLIENTS]));
});

afterEach(function (): void {
    removeDirectory($this->evidenceDirectory);
});

/**
 * @param  array<string, array{string, int}>  $answers  Body and status by table and client version
 */
function fakeClientArchives(array $answers = []): void
{
    Http::fake(['wago.tools/db2/*' => function (Request $request) use ($answers) {
        $table = explode('/', (string) parse_url($request->url(), PHP_URL_PATH))[2];
        $version = (string) $request['build'];
        [$body, $status] = $answers[$table.' '.$version] ?? [CLIENT_TABLES[$table][$version] ?? '', isset(CLIENT_TABLES[$table][$version]) ? 200 : 404];

        return Http::response($body, $status);
    }]);
}

/**
 * @return array<string, string>
 */
function builtFiles(string $directory): array
{
    $files = [];

    foreach (glob($directory.'/blizzard/*') as $path) {
        $files[basename($path, '.csv')] = (string) file_get_contents($path);
    }

    return $files;
}

test('each type is dated by its own proof', function (string $file): void {
    fakeClientArchives();

    $this->artisan('app:expansion-evidence-build')->assertSuccessful();

    expect(builtFiles($this->evidenceDirectory)[$file])->toBe(BUILT_EVIDENCE[$file]);
})->with(array_keys(BUILT_EVIDENCE));

test('building twice from the same clients gives the same files, without reading the database', function (): void {
    fakeClientArchives();
    DB::connection()->beforeExecuting(function (string $query): void {
        throw new LogicException('Unexpected query: '.$query);
    });

    $this->artisan('app:expansion-evidence-build')->assertSuccessful();
    $first = builtFiles($this->evidenceDirectory);
    $this->artisan('app:expansion-evidence-build')->assertSuccessful();

    expect($first)->toHaveCount(7)
        ->and(builtFiles($this->evidenceDirectory))->toBe($first);
});

test('a past client is asked by its version alone, a product would answer with the live one', function (): void {
    fakeClientArchives();

    $this->artisan('app:expansion-evidence-build')->assertSuccessful();

    $queries = Http::recorded()->map(fn (array $exchange): array => $exchange[0]->data())->all();

    expect($queries)->not->toBeEmpty()
        ->each(fn ($query) => $query->toHaveKeys(['build'])->toHaveCount(1));
});

test('a client that cannot be read stops the build and leaves every file as it was', function (string $table, string $body, int $status): void {
    foreach (BUILT_EVIDENCE as $file => $contents) {
        file_put_contents(sprintf('%s/blizzard/%s.csv', $this->evidenceDirectory, $file), $contents."previous\n");
    }

    $before = builtFiles($this->evidenceDirectory);
    fakeClientArchives([$table => [$body, $status]]);

    $this->artisan('app:expansion-evidence-build')->assertFailed();

    expect(builtFiles($this->evidenceDirectory))->toBe($before);
})->with([
    'server error' => ['QuestV2 4.4.2.60895', '', 500],
    'unknown version' => ['QuestV2 4.4.2.60895', 'Invalid build', 400],
    'partial content' => ['QuestV2 4.4.2.60895', "ID,UniqueBitFlag\n2,0\n", 206],
    'empty body' => ['QuestV2 4.4.2.60895', '', 200],
    'page instead of a table' => ['QuestV2 4.4.2.60895', "<html>\n</html>", 200],
    'the last table read' => ['ItemSparse 9.0.1.35917', '', 500],
    'the tiers of the recipes' => ['SkillLine 9.0.1.35917', "ID\n2500\n", 200],
]);

test('a manifest that skips an expansion or cannot be read stops the build', function (?string $manifest): void {
    fakeClientArchives();
    $path = $this->evidenceDirectory.'/manifest.json';
    $manifest === null ? File::delete($path) : file_put_contents($path, $manifest);

    $this->artisan('app:expansion-evidence-build')->assertFailed();

    expect(builtFiles($this->evidenceDirectory))->toBe([]);
})->with([
    'missing' => [null],
    'no list' => ['{}'],
    'an expansion skipped' => ['{"retail":["7.3.5.25848","9.0.1.35917"],"classic":["1.14.4.51829"]}'],
]);

test('the evidence of the repository is complete and readable', function (): void {
    $store = new ExpansionEvidenceStore;
    $loaded = $store->load();

    expect($store->manifest()->retail)->toHaveCount(12)
        ->and($store->manifest()->classic)->toHaveCount(5)
        ->and(array_keys($loaded->evidence->blizzard))->toBe(array_column(ClassifiedType::cases(), 'value'))
        ->and($loaded->evidence->blizzard)->each->not->toBeEmpty()
        ->and($loaded->evidence->recipeTiers)->not->toBeEmpty()
        ->and($loaded->fingerprint)->toHaveLength(64);
});
