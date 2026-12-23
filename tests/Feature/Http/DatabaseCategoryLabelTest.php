<?php

declare(strict_types=1);

use App\Application\Services\DatabaseSeoService;
use App\Models\WowAppearance;
use App\Models\WowDecor;
use App\Models\WowMount;
use App\Models\WowPet;

const TECHNICAL_IDENTIFIER = '/\b(TODO|Other|Past Limited Time)\b|\b[A-Z]{3,}\b/';

function seedTechnicalCategories(): void
{
    foreach (['TODO', 'Other', 'Past Limited Time', 'Raiding With Leashes', 'Pet Battle Dungeon'] as $category) {
        WowPet::factory()->create(['category' => $category, 'is_active' => true]);
    }

    foreach (['Mounts', 'PVP', 'Other', 'Mythic+'] as $category) {
        WowMount::factory()->create(['category' => $category, 'is_active' => true]);
    }

    foreach (['Undiscovered', 'PVP', 'Neighbourhoods'] as $category) {
        WowDecor::factory()->create(['category' => $category, 'is_active' => true]);
    }

    foreach (['CHEST', 'TWOHWEAPON', 'WEAPONOFFHAND'] as $slot) {
        WowAppearance::factory()->create(['slot' => $slot, 'is_active' => true]);
    }
}

/**
 * @return array{title: string, heading: string, description: string}
 */
function labelledMetaOf(string $url): array
{
    /** @var array{props: array{meta: array{title: string, heading: string, description: string}}} $page */
    $page = test()->get((string) parse_url($url, PHP_URL_PATH))->assertOk()->viewData('page');

    return $page['props']['meta'];
}

test('no french title or heading of the database shows a technical identifier', function (): void {
    seedTechnicalCategories();

    foreach (resolve(DatabaseSeoService::class)->getSitemapUrls() as $url) {
        $meta = labelledMetaOf($url);

        expect($meta['title'])->not->toMatch(TECHNICAL_IDENTIFIER)
            ->and($meta['heading'])->not->toMatch(TECHNICAL_IDENTIFIER);
    }
});

test('a technical category is named in the language of the page', function (string $path, string $heading, string $title): void {
    seedTechnicalCategories();

    $meta = labelledMetaOf($path);

    expect($meta['heading'])->toBe($heading)
        ->and($meta['title'])->toContain($title);
})->with([
    ['/base-de-donnees/mascottes/todo', 'Mascottes À classer', 'Mascottes À classer WoW'],
    ['/base-de-donnees/mascottes/past-limited-time', 'Mascottes Anciennes offres limitées', 'Mascottes Anciennes offres limitées WoW'],
    ['/base-de-donnees/montures/pvp', 'Montures JcJ', 'Montures JcJ WoW'],
    ['/base-de-donnees/garde-robe/twohweapon', 'Garde-robe : Arme à deux mains', 'Transmogrification WoW Arme à deux mains'],
    ['/en/database/pets/todo', 'Unsorted Pets', 'WoW Unsorted Pets'],
    ['/en/database/appearances/chest', 'Appearances: Chest', 'WoW Transmog Chest'],
]);

test('a category unknown to the labels shows a generic label instead of its identifier', function (): void {
    WowMount::factory()->create(['category' => 'BRAND_NEW', 'is_active' => true]);

    $meta = labelledMetaOf('/base-de-donnees/montures/brand-new');

    expect($meta['heading'])->toBe('Montures Catégorie non répertoriée')
        ->and($meta['title'])->not->toContain('BRAND_NEW')
        ->and($meta['description'])->not->toContain('BRAND_NEW');
});
