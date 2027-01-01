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
        '9.0.1.35917' => "ID,ItemID,ItemAppearanceID\n1,700,50\n2,701,50\n3,702,51\n4,703,52\n5,700,53\n6,704,0\n",
        '1.14.4.51829' => "ID,ItemID\n1,1\n",
        '2.5.6.71321' => "ID,ItemID\n1,701\n",
        '3.4.5.63697' => "ID,ItemID\n1,700\n2,701\n",
        '4.4.2.60895' => "ID,ItemID\n1,700\n2,701\n",
    ],
    'ItemSparse' => ['9.0.1.35917' => "ID,ExpansionID\n700,2\n701,1\n702,6\n703,10\n"],
];

const PINNED_ATT = 'aaace29b061725785d959be39b628359373d002a';

const ATT_LICENSE = "MIT License\n\nCopyright (c) 2026 AllTheThings WoW Addon\n";

const ATT_CATEGORIES = [
    'Zones' => <<<'LUA'
        local ach,h,mnt,p,q,r,s=_.CreateAchievement,_.CreateCustomHeader,_.CreateMount,_.CreateSpecies,_.CreateQuest,_.CreateRecipe,_.CreateItemSource;
        categories.Zones=
        h(-1,{g={q(3),h(-2,{awp=30002,g={q(1),q(2,{awp=70300}),ach(6),r(3000),r(999),mnt(458),p(39),s(1,700,{awp=70003}),s(2,701,{awp=40003}),s(3,702),s(6,704),s(88,1)}})}})
        LUA,
    'Holidays' => <<<'LUA'
        local cq,gach,h,hqt,hqtbr,q=_.CreateCharacterUnlockQuest,_.CreateGuildAchievement,_.CreateCustomHeader,_.CreateHQT,_.CreateHQTBonusRep,_.CreateQuest;
        categories.Holidays=
        h(-1,{awp=40003,g={q(2),hqt(4,{awp=90001}),cq(5),hqtbr(6),gach(12)}})
        LUA,
];

const BUILT_ATT = [
    'achievement' => "id,patch,filing\n6,30002,Zones\n12,40003,Holidays\n",
    'appearance' => "id,patch,filing\n50,40003,Zones\n51,30002,Zones\n",
    'mount' => "id,patch,filing\n6,30002,Zones\n7,30002,Zones\n",
    'pet' => "id,patch,filing\n39,30002,Zones\n",
    'quest' => "id,patch,filing\n1,30002,Zones\n2,40003,Holidays|Zones\n3,,Zones\n4,90001,Holidays\n5,40003,Holidays\n6,40003,Holidays\n",
    'recipe' => "id,patch,filing\n100,30002,Zones\n102,30002,Zones\n103,30002,Zones\n",
];

const BUILT_EVIDENCE = [
    'achievement' => "id,expansion,method,version\n6,2,client,3.4.5.63697\n7,5,category,9.0.1.35917\n8,,silent_category,9.0.1.35917\n9,,undecided,7.3.5.25848\n10,7,client,8.0.1.26926\n",
    'appearance' => "id,expansion,method,version\n50,1,item,2.5.6.71321\n51,6,item_expansion,9.0.1.35917\n52,,undecided,7.3.5.25848\n53,8,client,9.0.1.35917\n",
    'mount' => "id,expansion,method,version\n6,0,spell,1.14.4.51829\n7,8,client,9.0.1.35917\n8,,undecided,7.3.5.25848\n",
    'pet' => "id,expansion,method,version\n2,,undecided,7.3.5.25848\n39,1,spell,2.5.6.71321\n",
    'quest' => "id,expansion,method,version\n1,0,client,1.14.4.51829\n2,3,client,4.4.2.60895\n3,,undecided,7.3.5.25848\n4,8,client,9.0.1.35917\n",
    'recipe' => "id,expansion,method,version\n100,2,spell,3.4.5.63697\n101,,undecided,7.3.5.25848\n102,8,client,9.0.1.35917\n103,8,client,9.0.1.35917\n",
    'recipe_tier' => "id,tier_id,expansion\n100,2500,1\n101,0,\n102,2501,0\n103,2999,\n",
];

beforeEach(function (): void {
    $this->evidenceDirectory = useTestExpansionEvidence();
    file_put_contents($this->evidenceDirectory.'/manifest.json', json_encode(['retail' => RETAIL_CLIENTS, 'classic' => CLASSIC_CLIENTS, 'att' => PINNED_ATT]));
});

afterEach(function (): void {
    removeDirectory($this->evidenceDirectory);
});

/**
 * @param  array<string, array{string, int}>  $answers  Body and status by table and client version
 * @param  array<string, mixed>  $attAnswers
 */
function fakeClientArchives(array $answers = [], array $attAnswers = []): void
{
    Http::fake(['wago.tools/db2/*' => function (Request $request) use ($answers) {
        $table = explode('/', (string) parse_url($request->url(), PHP_URL_PATH))[2];
        $version = (string) $request['build'];
        [$body, $status] = $answers[$table.' '.$version] ?? [CLIENT_TABLES[$table][$version] ?? '', isset(CLIENT_TABLES[$table][$version]) ? 200 : 404];

        return Http::response($body, $status);
    }, ...fakeAtt($attAnswers)]);
}

/**
 * ReferenceDB.lua is listed but cannot be read: it holds texts and no element.
 *
 * @param  array<string, mixed>  $answers
 * @return array<string, mixed>
 */
function fakeAtt(array $answers = []): array
{
    $files = [];

    foreach (ATT_CATEGORIES as $name => $lua) {
        $files['raw.githubusercontent.com/*/'.PINNED_ATT.'/db/Standard/Categories/'.$name.'.lua'] = Http::response($lua);
    }

    return [
        ...$answers,
        ...$files,
        'raw.githubusercontent.com/*/'.PINNED_ATT.'/LICENSE' => Http::response(ATT_LICENSE),
        'raw.githubusercontent.com/*' => Http::response('404: Not Found', 404),
        'api.github.com/*?ref='.PINNED_ATT => Http::response([
            ['name' => 'Holidays.lua', 'type' => 'file'],
            ['name' => 'ReferenceDB.lua', 'type' => 'file'],
            ['name' => 'Zones.lua', 'type' => 'file'],
        ]),
    ];
}

/**
 * @return array<string, string>
 */
function builtFiles(string $directory): array
{
    $files = [];

    foreach (glob($directory.'/*/*') as $path) {
        $files[basename(dirname($path)).'/'.basename($path, '.csv')] = (string) file_get_contents($path);
    }

    return $files;
}

test('each type is dated by its own proof', function (string $file): void {
    fakeClientArchives();

    $this->artisan('app:expansion-evidence-build')->assertSuccessful();

    expect(builtFiles($this->evidenceDirectory)['blizzard/'.$file])->toBe(BUILT_EVIDENCE[$file]);
})->with(array_keys(BUILT_EVIDENCE));

test('ATT gives the oldest patch and the files of each element, under the identifiers of the catalogue', function (string $type): void {
    fakeClientArchives();

    $this->artisan('app:expansion-evidence-build')->assertSuccessful();

    expect(builtFiles($this->evidenceDirectory)['att/'.$type])->toBe(BUILT_ATT[$type]);
})->with(array_keys(BUILT_ATT));

test('the licence of ATT comes with its snapshot', function (): void {
    fakeClientArchives();

    $this->artisan('app:expansion-evidence-build')->assertSuccessful();

    expect(builtFiles($this->evidenceDirectory)['att/LICENSE'])->toBe(ATT_LICENSE);
});

test('building twice from the same clients gives the same files, without reading the database', function (): void {
    fakeClientArchives();
    DB::connection()->beforeExecuting(function (string $query): void {
        throw new LogicException('Unexpected query: '.$query);
    });

    $this->artisan('app:expansion-evidence-build')->assertSuccessful();
    $first = builtFiles($this->evidenceDirectory);
    $this->artisan('app:expansion-evidence-build')->assertSuccessful();

    expect($first)->toHaveCount(14)
        ->and(builtFiles($this->evidenceDirectory))->toBe($first);
});

test('a past client is asked by its version alone, a product would answer with the live one', function (): void {
    fakeClientArchives();

    $this->artisan('app:expansion-evidence-build')->assertSuccessful();

    $queries = Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'wago.tools'))->map(fn (array $exchange): array => $exchange[0]->data())->all();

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

test('a file of ATT that cannot be read stops the build and leaves every file as it was', function (string $url, mixed $body, int $status): void {
    file_put_contents($this->evidenceDirectory.'/blizzard/quest.csv', "previous\n");
    fakeClientArchives(attAnswers: [$url => Http::response($body, $status)]);

    $this->artisan('app:expansion-evidence-build')->assertFailed();

    expect(builtFiles($this->evidenceDirectory))->toBe(['blizzard/quest' => "previous\n"]);
})->with([
    'the list refused' => ['api.github.com/*', ['message' => 'API rate limit exceeded'], 403],
    'the list in another shape' => ['api.github.com/*', ['message' => 'moved'], 200],
    'an empty list' => ['api.github.com/*', [], 200],
    'a category refused' => ['*/Zones.lua', '', 500],
    'an empty category' => ['*/Zones.lua', '', 200],
    'a cut category' => ['*/Zones.lua', "local q=_.CreateQuest;\nq(1,{", 200],
    'the licence refused' => ['*/LICENSE', '404: Not Found', 404],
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
        ->and(array_keys($loaded->evidence->att))->toBe(array_column(ClassifiedType::cases(), 'value'))
        ->and($loaded->evidence->att)->each->not->toBeEmpty()
        ->and($loaded->fingerprint)->toHaveLength(64);
});

test('the repository keeps the licence of ATT next to its snapshot', function (): void {
    expect(file_get_contents(database_path('data/expansion-evidence/att/LICENSE')))
        ->toContain('MIT License', 'Copyright (c) 2026 AllTheThings WoW Addon');
});
