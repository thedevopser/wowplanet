<?php

declare(strict_types=1);

use App\Application\Seo\ListingCollection;
use App\Application\Seo\ListingFacts;
use App\Application\Seo\ListingIntroduction;
use App\Application\Seo\ListingScope;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;

/**
 * @param  array<string, string>  $lines
 */
function introductionIn(string $locale, array $lines): ListingIntroduction
{
    $arrayLoader = new ArrayLoader;
    $arrayLoader->addMessages($locale, '*', $lines, '*');

    return new ListingIntroduction(new Translator($arrayLoader, $locale));
}

function frenchIntroduction(): ListingIntroduction
{
    return introductionIn('fr', [
        'database.intro.mounts.section' => ':count montures, toutes catégories confondues',
        'database.intro.decors.expansion' => ':count décorations de :scope',
        'database.intro.decors.category' => ':count décorations de la catégorie :scope',
        'database.intro.quests.expansion' => ':count quêtes de :scope',
        'database.intro.appearances.slot' => ':count apparences pour l’emplacement :scope',
        'database.intro.recipes.profession' => ':count recettes du métier :scope',
        'database.intro.with_sources' => ':listing, surtout obtenues :sources.',
        'database.intro.without_sources' => ':listing.',
        'database.intro.sources.two' => ':first et :second',
        'database.intro.sources.three' => ':first, :second et :third',
        'database.intro.source.vendor' => 'auprès de vendeurs',
        'database.intro.source.achievement' => 'par des hauts-faits',
        'database.intro.source.quest' => 'en quête',
        'database.intro.source.raid_drop' => 'sur les boss de raid',
    ]);
}

test('a listing with sources names its count, its expansion and its two main sources', function (): void {
    $listingFacts = ListingFacts::scoped(ListingCollection::Decors, ListingScope::Expansion, 'Battle for Azeroth', 210, [
        'Vendor' => 120,
        'Achievement' => 60,
    ]);

    expect(frenchIntroduction()->compose($listingFacts))
        ->toBe('210 décorations de Battle for Azeroth, surtout obtenues auprès de vendeurs et par des hauts-faits.');
});

test('a listing names at most three sources, the largest first', function (): void {
    $listingFacts = ListingFacts::scoped(ListingCollection::Decors, ListingScope::Category, 'Durée limitée', 40, [
        'Quest' => 5,
        'Raid Drop' => 3,
        'Vendor' => 20,
        'Achievement' => 10,
    ]);

    expect(frenchIntroduction()->compose($listingFacts))
        ->toBe('40 décorations de la catégorie Durée limitée, surtout obtenues auprès de vendeurs, par des hauts-faits et en quête.');
});

test('a listing with a single known source names it alone', function (): void {
    $listingFacts = ListingFacts::section(ListingCollection::Mounts, 12, ['Raid Drop' => 4, 'Undiscovered Sources' => 8]);

    expect(frenchIntroduction()->compose($listingFacts))
        ->toBe('12 montures, toutes catégories confondues, surtout obtenues sur les boss de raid.');
});

test('a listing without any known source stops before the sources', function (array $itemCountsBySource): void {
    $listingFacts = ListingFacts::section(ListingCollection::Mounts, 12, $itemCountsBySource);

    expect(frenchIntroduction()->compose($listingFacts))->toBe('12 montures, toutes catégories confondues.');
})->with([
    'no source at all' => [[]],
    'only sources nobody can file' => [['Undiscovered Sources' => 12]],
]);

test('a collection without sources is told apart by its expansion, its slot or its profession', function (ListingFacts $listingFacts, string $introduction): void {
    expect(frenchIntroduction()->compose($listingFacts))->toBe($introduction);
})->with([
    'quests of an expansion' => [ListingFacts::scoped(ListingCollection::Quests, ListingScope::Expansion, 'Legion', 812), '812 quêtes de Legion.'],
    'appearances of a slot' => [ListingFacts::scoped(ListingCollection::Appearances, ListingScope::Slot, 'Torse', 95), '95 apparences pour l’emplacement Torse.'],
    'recipes of a profession' => [ListingFacts::scoped(ListingCollection::Recipes, ListingScope::Profession, 'Alchimie', 312), '312 recettes du métier Alchimie.'],
]);

test('the count is written the way the language of the page writes numbers', function (): void {
    $english = introductionIn('en', [
        'database.intro.mounts.section' => ':count mounts across every category',
        'database.intro.without_sources' => ':listing.',
    ]);

    expect($english->compose(ListingFacts::section(ListingCollection::Mounts, 1663)))->toBe('1,663 mounts across every category.')
        ->and(frenchIntroduction()->compose(ListingFacts::section(ListingCollection::Mounts, 1663)))->toBe("1\u{202F}663 montures, toutes catégories confondues.");
});

test('two different listings never share an introduction', function (): void {
    $introductions = array_map(frenchIntroduction()->compose(...), [
        ListingFacts::section(ListingCollection::Mounts, 40, ['Vendor' => 10]),
        ListingFacts::scoped(ListingCollection::Decors, ListingScope::Expansion, 'Legion', 40, ['Vendor' => 10]),
        ListingFacts::scoped(ListingCollection::Decors, ListingScope::Expansion, 'Midnight', 40, ['Vendor' => 10]),
        ListingFacts::scoped(ListingCollection::Decors, ListingScope::Category, 'Legion', 40, ['Vendor' => 10]),
        ListingFacts::scoped(ListingCollection::Decors, ListingScope::Expansion, 'Legion', 41, ['Vendor' => 10]),
        ListingFacts::scoped(ListingCollection::Decors, ListingScope::Expansion, 'Legion', 40, ['Quest' => 10]),
        ListingFacts::scoped(ListingCollection::Quests, ListingScope::Expansion, 'Legion', 40),
    ]);

    expect(array_unique($introductions))->toHaveCount(count($introductions));
});

test('a listing cannot hold a negative number of items', function (): void {
    ListingFacts::section(ListingCollection::Mounts, -1);
})->throws(InvalidArgumentException::class, 'A listing cannot hold -1 items.');

test('a scoped listing needs a label for its scope', function (): void {
    ListingFacts::scoped(ListingCollection::Quests, ListingScope::Expansion, ' ', 10);
})->throws(InvalidArgumentException::class, 'A scoped listing needs a label for its scope.');

test('a collection is only cut by the scopes its pages offer', function (ListingCollection $listingCollection, ListingScope $listingScope): void {
    ListingFacts::scoped($listingCollection, $listingScope, 'Legion', 10);
})->with([
    'quests by category' => [ListingCollection::Quests, ListingScope::Category],
    'mounts by slot' => [ListingCollection::Mounts, ListingScope::Slot],
    'appearances by expansion' => [ListingCollection::Appearances, ListingScope::Expansion],
    'recipes by expansion' => [ListingCollection::Recipes, ListingScope::Expansion],
    'achievements by profession' => [ListingCollection::Achievements, ListingScope::Profession],
])->throws(InvalidArgumentException::class);

test('the scope of a whole section is not a scope a listing can be cut by', function (): void {
    ListingFacts::scoped(ListingCollection::Mounts, ListingScope::Section, 'Legion', 10);
})->throws(InvalidArgumentException::class);

test('a translation that names a group of lines instead of a sentence is refused', function (): void {
    $arrayLoader = new ArrayLoader;
    $arrayLoader->addMessages('fr', 'database', ['intro' => ['mounts' => ['section' => ['count' => ':count']]]]);

    new ListingIntroduction(new Translator($arrayLoader, 'fr'))->compose(ListingFacts::section(ListingCollection::Mounts, 12));
})->throws(UnexpectedValueException::class, 'Translation key "database.intro.mounts.section" names a group of lines, not a sentence.');
