<?php

declare(strict_types=1);

use App\Models\WowAchievement;
use App\Models\WowProfession;
use App\Models\WowQuest;
use App\Models\WowRecipe;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * @param  array<string, int|string|bool|null>  $attributes
 */
function searchedQuest(int $id, string $nameFr, ?string $nameEn = null, array $attributes = []): void
{
    WowQuest::factory()->create(['id' => $id, 'name_fr' => $nameFr, 'name_en' => $nameEn, 'expansion_id' => 3, ...$attributes]);
}

/**
 * @param  array<string, int|string|null>  $origin
 */
function recordOrigin(string $table, int $id, array $origin): void
{
    DB::table($table)->where('id', $id)->update($origin);
}

/**
 * @param  array<string, int|string>  $parameters
 */
function searchOrigins(TestCase $testCase, array $parameters): TestResponse
{
    return $testCase->withSession(adminSession())
        ->getJson('/api/admin/expansion-origins?'.http_build_query($parameters))
        ->assertOk();
}

/**
 * @param  array<string, int|string>  $parameters
 * @return list<string>
 */
function foundElements(TestCase $testCase, array $parameters): array
{
    return array_map(
        static fn (array $item): string => $item['type'].' '.$item['id'],
        searchOrigins($testCase, $parameters)->json('items'),
    );
}

test('a quest is found with the expansion shown by the site and its recorded origin', function (): void {
    searchedQuest(25205, 'Le loup et le kodo', 'The Wolf and The Kodo');
    recordOrigin('wow_quests', 25205, ['origin_source' => 'blizzard', 'origin_method' => 'client', 'origin_version' => '4.4.2.60895']);

    searchOrigins($this, ['search' => 'kodo'])->assertExactJson([
        'items' => [[
            'type' => 'quest',
            'id' => 25205,
            'nameFr' => 'Le loup et le kodo',
            'nameEn' => 'The Wolf and The Kodo',
            'profession' => null,
            'wowheadId' => 25205,
            'expansion' => 3,
            'origin' => ['source' => 'blizzard', 'method' => 'client', 'version' => '4.4.2.60895', 'patch' => null, 'tierId' => null, 'arrival' => null],
        ]],
        'total' => 1,
        'page' => 1,
        'pageCount' => 1,
        'perPage' => 50,
    ]);
});

test('a recipe gives its profession, its tier and its arrival', function (): void {
    $profession = WowProfession::factory()->create(['name_fr' => 'Travail du cuir']);
    WowRecipe::factory()->create(['id' => 3343, 'name_fr' => 'Sac en cuir de kodo', 'name_en' => null, 'profession_id' => $profession->id, 'expansion_id' => 0, 'wowhead_spell_id' => 5081]);
    recordOrigin('wow_recipes', 3343, ['origin_source' => 'tier', 'origin_method' => 'spell', 'origin_version' => '1.14.4.51829', 'origin_tier_id' => 2532, 'origin_arrival' => 0]);

    expect(searchOrigins($this, ['search' => 'kodo'])->json('items.0'))->toBe([
        'type' => 'recipe',
        'id' => 3343,
        'nameFr' => 'Sac en cuir de kodo',
        'nameEn' => null,
        'profession' => 'Travail du cuir',
        'wowheadId' => 5081,
        'expansion' => 0,
        'origin' => ['source' => 'tier', 'method' => 'spell', 'version' => '1.14.4.51829', 'patch' => null, 'tierId' => 2532, 'arrival' => 0],
    ]);
});

test('a recipe without a spell has no page on Wowhead', function (?int $spell): void {
    WowRecipe::factory()->create(['id' => 1, 'name_fr' => 'Kodo', 'wowhead_spell_id' => $spell]);

    expect(searchOrigins($this, ['search' => 'kodo'])->json('items.0.wowheadId'))->toBeNull();
})->with(['unknown' => [null], 'zero' => [0]]);

test('an element the rule never classified has no origin', function (): void {
    searchedQuest(1, 'Kodo');

    expect(searchOrigins($this, ['search' => 'kodo'])->json('items.0'))->toMatchArray(['expansion' => 3, 'origin' => null]);
});

test('an element without evidence keeps the record of it', function (): void {
    searchedQuest(1, 'Kodo', attributes: ['expansion_id' => 99]);
    recordOrigin('wow_quests', 1, ['origin_source' => 'none']);

    expect(searchOrigins($this, ['search' => 'kodo'])->json('items.0.origin.source'))->toBe('none');
});

test('a name is found whatever its case, its accents, its ligatures and its apostrophes', function (string $search): void {
    searchedQuest(38019, 'L’œil de Yotnar', 'Yotnar’s Éye');
    searchedQuest(2, 'Autre chose', 'Something else');

    expect(foundElements($this, ['search' => $search]))->toBe(['quest 38019']);
})->with([
    'lower case' => ['yotnar'],
    'upper case' => ['YOTNAR'],
    'ligature and apostrophe' => ["l'oeil de yot"],
    'as it is written' => ['L’œil de Yotnar'],
    'accent typed' => ['ŷotnar'],
    'English name' => ["yotnar's eye"],
    'surrounding spaces' => ['  yotnar '],
]);

test('the signs of a pattern are searched as they are typed', function (string $search, string $name): void {
    searchedQuest(1, $name);
    searchedQuest(2, 'Cent fois 100 kodos');

    expect(foundElements($this, ['search' => $search]))->toBe(['quest 1']);
})->with([
    'percent' => ['100%', 'Kodo à 100%'],
    'full-width percent' => ['100％', 'Kodo à 100%'],
    'underscore' => ['_', 'Kodo_test'],
    'backslash' => ['\\', 'Kodo\\test'],
]);

test('the element with the exact identifier comes first, then the names in French order', function (): void {
    searchedQuest(25205, 'Le loup et le kodo');
    searchedQuest(1, 'Zone 25205');
    searchedQuest(2, 'Écho 25205');
    searchedQuest(3, 'Fin 25205');
    searchedQuest(252051, 'Autre identifiant');

    expect(foundElements($this, ['search' => '25205']))->toBe(['quest 25205', 'quest 2', 'quest 3', 'quest 1']);
});

test('elements of the same name follow the order of the types, then the identifier', function (): void {
    WowRecipe::factory()->create(['id' => 1, 'name_fr' => 'Kodo']);
    WowAchievement::factory()->create(['id' => 2, 'name_fr' => 'Kodo']);
    searchedQuest(4, 'Kodo');
    searchedQuest(3, 'Kodo');

    expect(foundElements($this, ['search' => 'kodo']))->toBe(['quest 3', 'quest 4', 'achievement 2', 'recipe 1']);
});

test('an identifier too large for any element finds nothing', function (): void {
    searchedQuest(1, 'Kodo');

    expect(foundElements($this, ['search' => '99999999999999999999999']))->toBe([]);
});

test('a type keeps its elements only, and an unknown one is ignored', function (string $type, array $expected): void {
    searchedQuest(7, 'Kodo');
    WowAchievement::factory()->create(['id' => 7, 'name_fr' => 'Kodo']);
    WowRecipe::factory()->create(['id' => 7, 'name_fr' => 'Kodo']);

    expect(foundElements($this, ['search' => '7', 'type' => $type]))->toBe($expected);
})->with([
    'quests' => ['quest', ['quest 7']],
    'achievements' => ['achievement', ['achievement 7']],
    'recipes' => ['recipe', ['recipe 7']],
    'a type without origin' => ['mount', ['quest 7', 'achievement 7', 'recipe 7']],
    'unknown' => ['dragon', ['quest 7', 'achievement 7', 'recipe 7']],
]);

test('an inactive element is not found', function (): void {
    searchedQuest(1, 'Kodo', attributes: ['is_active' => false]);

    expect(foundElements($this, ['search' => 'kodo']))->toBe([])
        ->and(foundElements($this, ['search' => '1']))->toBe([]);
});

test('a page holds fifty elements, and a page out of range gives the nearest one', function (int|string $page, int $shown, int $items): void {
    foreach (range(1, 51) as $id) {
        searchedQuest($id, sprintf('Kodo %02d', $id));
    }

    $testResponse = searchOrigins($this, ['search' => 'kodo', 'page' => $page]);

    expect($testResponse->json())->toMatchArray(['total' => 51, 'page' => $shown, 'pageCount' => 2, 'perPage' => 50])
        ->and($testResponse->json('items'))->toHaveCount($items);
})->with([
    'first' => [1, 1, 50],
    'second' => [2, 2, 1],
    'past the last' => [9, 2, 1],
    'negative' => [-3, 1, 50],
    'not a number' => ['kodo', 1, 50],
]);

test('an empty search gives an empty list without reading the catalogue', function (string $search): void {
    searchedQuest(1, 'Kodo');
    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    searchOrigins($this, ['search' => $search])->assertExactJson(['items' => [], 'total' => 0, 'page' => 1, 'pageCount' => 1, 'perPage' => 50]);

    expect(implode("\n", $queries))->not->toContain('wow_quests');
})->with(['nothing' => [''], 'spaces' => ['   ']]);

test('only the administrator reads an origin', function (?string $bnetUserId): void {
    searchedQuest(1, 'Kodo');

    $this->withSession($bnetUserId === null ? [] : playerSession($bnetUserId))
        ->getJson('/api/admin/expansion-origins?search=kodo')
        ->assertForbidden()
        ->assertJsonMissingPath('items');
})->with(['anonymous' => [null], 'a player' => ['42']]);

test('the page opens the search that its address describes, without a report', function (string $query, array $expected): void {
    $this->withSession(adminSession())->get('/admin/expansions?view=search'.$query)
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->component('AdminExpansionsPage')
            ->where('view', 'search')
            ->where('originSearch', $expected)
            ->where('reclassification', null));
})->with([
    'nothing' => ['', ['search' => '', 'type' => null, 'page' => 1]],
    'everything' => ['&search=+kodo+&type=recipe&page=2', ['search' => 'kodo', 'type' => 'recipe', 'page' => 2]],
    'unknown values' => ['&search[]=kodo&type=mount&page=-1', ['search' => '', 'type' => null, 'page' => 1]],
]);

test('the other tabs do not carry a search', function (): void {
    $this->withSession(adminSession())->get('/admin/expansions?search=kodo')
        ->assertInertia(fn (Assert $assert): Assert => $assert->where('view', 'summary')->where('originSearch', null));
});
