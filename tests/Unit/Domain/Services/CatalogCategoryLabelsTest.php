<?php

declare(strict_types=1);

use App\Domain\Exceptions\UnknownCatalogCategoryException;
use App\Domain\Services\CatalogCategoryLabels;
use App\Domain\ValueObjects\CatalogCollection;

beforeEach(function (): void {
    $this->labels = new CatalogCategoryLabels;
});

it('gives a technical category the key of its label', function (CatalogCollection $catalogCollection, string $category, string $key): void {
    expect($this->labels->keyFor($catalogCollection, $category))->toBe($key);
})->with([
    [CatalogCollection::Pets, 'TODO', 'seo.database.categories.unsorted'],
    [CatalogCollection::Pets, 'Other', 'seo.database.categories.other'],
    [CatalogCollection::Pets, 'Past Limited Time', 'seo.database.categories.past_limited_time'],
    [CatalogCollection::Pets, 'Promotional', 'seo.database.categories.promotion'],
    [CatalogCollection::Pets, 'World Event', 'seo.database.categories.world_events'],
    [CatalogCollection::Mounts, 'Mounts', 'seo.database.categories.miscellaneous'],
    [CatalogCollection::Mounts, 'PVP', 'seo.database.categories.pvp'],
    [CatalogCollection::Mounts, 'Mythic+', 'seo.database.categories.mythic_plus'],
    [CatalogCollection::Decors, 'Undiscovered', 'seo.database.categories.undiscovered'],
    [CatalogCollection::Decors, 'Neighbourhoods', 'seo.database.categories.neighbourhoods'],
    [CatalogCollection::Appearances, 'CHEST', 'database.slots.CHEST'],
    [CatalogCollection::Appearances, 'TWOHWEAPON', 'database.slots.TWOHWEAPON'],
]);

it('gives an expansion the same label in every collection, whatever its spelling', function (CatalogCollection $catalogCollection, string $category, string $key): void {
    expect($this->labels->keyFor($catalogCollection, $category))->toBe($key);
})->with([
    [CatalogCollection::Decors, 'Battle for Azeroth', 'seo.database.categories.battle_for_azeroth'],
    [CatalogCollection::Mounts, 'Battle for Azeroth', 'seo.database.categories.battle_for_azeroth'],
    [CatalogCollection::Decors, 'Burning Crusade', 'seo.database.categories.the_burning_crusade'],
    [CatalogCollection::Pets, 'The Burning Crusade', 'seo.database.categories.the_burning_crusade'],
]);

it('refuses a category it does not know', function (): void {
    $this->labels->keyFor(CatalogCollection::Pets, 'Brand New Category');
})->throws(UnknownCatalogCategoryException::class, 'Brand New Category');

it('does not lend a category of one collection to another', function (): void {
    $this->labels->keyFor(CatalogCollection::Decors, 'Mythic+');
})->throws(UnknownCatalogCategoryException::class);

it('refuses a slot it does not know', function (): void {
    $this->labels->keyFor(CatalogCollection::Appearances, 'TAIL');
})->throws(UnknownCatalogCategoryException::class);

it('tells an expansion apart from a themed category', function (string $category, bool $isExpansion): void {
    expect($this->labels->isExpansion($category))->toBe($isExpansion);
})->with([
    'an expansion' => ['Battle for Azeroth', true],
    'an older spelling of an expansion' => ['Burning Crusade', true],
    'a themed category' => ['Limited Time', false],
    'a wardrobe slot' => ['CHEST', false],
    'an unknown category' => ['Brand New Category', false],
]);
