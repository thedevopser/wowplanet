<?php

declare(strict_types=1);

use App\Application\Seo\ListingCollection;
use App\Application\Seo\ListingFacts;
use App\Application\Seo\ListingScope;

test('an empty listing is a listing of zero items', function (): void {
    expect(ListingFacts::section(ListingCollection::Mounts, 0)->itemCount)->toBe(0);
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
