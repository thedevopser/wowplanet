<?php

declare(strict_types=1);

use App\Application\Seo\ListingIndexability;
use App\Application\Services\DatabaseSeoService;
use App\Domain\ValueObjects\ExpansionId;
use App\Http\Localization\AppLocale;
use App\Http\Localization\LocalizedUrls;
use App\Models\WowAchievement;
use App\Models\WowAppearance;
use App\Models\WowDecor;
use App\Models\WowMount;
use App\Models\WowPet;
use App\Models\WowProfession;
use App\Models\WowQuest;
use App\Models\WowRecipe;

function seedCatalogueAcrossExpansions(): void
{
    foreach (['Battle for Azeroth', 'Cataclysm', 'PVP'] as $category) {
        WowDecor::factory()->count(ListingIndexability::MINIMUM_ITEMS)->create(['category' => $category, 'is_active' => true]);
        WowMount::factory()->count(ListingIndexability::MINIMUM_ITEMS)->create(['category' => $category, 'is_active' => true]);
        WowPet::factory()->count(ListingIndexability::MINIMUM_ITEMS)->create(['category' => $category, 'is_active' => true]);
    }

    foreach (['CHEST', 'HEAD'] as $slot) {
        WowAppearance::factory()->count(ListingIndexability::MINIMUM_ITEMS)->create(['slot' => $slot, 'is_active' => true]);
    }

    foreach ([ExpansionId::CATACLYSM, ExpansionId::BATTLE_FOR_AZEROTH, ExpansionId::THE_WAR_WITHIN] as $expansionId) {
        WowAchievement::factory()->count(ListingIndexability::MINIMUM_ITEMS)->create(['expansion_id' => $expansionId, 'is_active' => true]);
        WowQuest::factory()->count(ListingIndexability::MINIMUM_ITEMS)->create(['expansion_id' => $expansionId, 'is_active' => true]);
    }

    foreach (['Couture' => 'Tailoring', 'Alchimie' => 'Alchemy'] as $french => $english) {
        $wowProfession = WowProfession::factory()->create(['name_fr' => $french, 'name_en' => $english]);
        WowRecipe::factory()->count(ListingIndexability::MINIMUM_ITEMS)->create(['profession_id' => $wowProfession->id, 'is_active' => true]);
    }
}

/**
 * @return array{title: string, heading: string}
 */
function headedMetaOf(string $path): array
{
    /** @var array{props: array{meta: array{title: string, heading: string}}} $page */
    $page = test()->get($path)->assertOk()->viewData('page');

    return $page['props']['meta'];
}

/**
 * @return list<string>
 */
function databaseSitemapPaths(AppLocale $appLocale): array
{
    $localizedUrls = resolve(LocalizedUrls::class);

    return array_map(
        static fn (string $url): string => (string) parse_url($localizedUrls->absolute((string) parse_url($url, PHP_URL_PATH), $appLocale), PHP_URL_PATH),
        resolve(DatabaseSeoService::class)->getSitemapUrls(),
    );
}

test('the heading of a collection page by expansion names the collection and the expansion', function (string $path, string $heading): void {
    seedCatalogueAcrossExpansions();

    expect(headedMetaOf($path)['heading'])->toBe($heading);
})->with([
    ['/base-de-donnees/decorations/battle-for-azeroth', 'Décorations Battle for Azeroth'],
    ['/en/database/decor/battle-for-azeroth', 'Battle for Azeroth Decor'],
    ['/base-de-donnees/montures/cataclysm', 'Montures Cataclysm'],
    ['/base-de-donnees/mascottes/cataclysm', 'Mascottes Cataclysm'],
    ['/base-de-donnees/hauts-faits/cataclysm', 'Hauts-faits Cataclysm'],
    ['/en/database/quests/battle-for-azeroth', 'Battle for Azeroth Quests'],
]);

test('the main page of a collection keeps the generic term', function (string $path, string $heading, string $titleStart): void {
    seedCatalogueAcrossExpansions();

    $meta = headedMetaOf($path);

    expect($meta['heading'])->toBe($heading)
        ->and($meta['title'])->toStartWith($titleStart);
})->with([
    ['/base-de-donnees/decorations', 'Décorations', 'Décorations WoW'],
    ['/base-de-donnees/montures', 'Montures', 'Montures WoW'],
    ['/en/database/mounts', 'Mounts', 'WoW Mounts'],
]);

test('the title of a sub-page targets the collection and its expansion', function (string $path, string $target): void {
    seedCatalogueAcrossExpansions();

    expect(headedMetaOf($path)['title'])->toContain($target);
})->with([
    ['/base-de-donnees/decorations/battle-for-azeroth', 'Décorations Battle for Azeroth'],
    ['/en/database/decor/battle-for-azeroth', 'Battle for Azeroth Decor'],
    ['/base-de-donnees/montures/cataclysm', 'Montures Cataclysm'],
    ['/base-de-donnees/mascottes/cataclysm', 'Mascottes Cataclysm'],
    ['/base-de-donnees/hauts-faits/cataclysm', 'Hauts-faits Cataclysm'],
    ['/base-de-donnees/quetes/cataclysm', 'Quêtes Cataclysm'],
    ['/en/database/achievements/cataclysm', 'Cataclysm Achievements'],
]);

test('a wardrobe page by slot has a heading of its own', function (): void {
    seedCatalogueAcrossExpansions();

    $headings = array_map(
        static fn (string $path): string => headedMetaOf($path)['heading'],
        ['/base-de-donnees/garde-robe', '/base-de-donnees/garde-robe/chest', '/base-de-donnees/garde-robe/head'],
    );

    expect(array_unique($headings))->toHaveCount(3);
});

test('no two database pages of the sitemap share a heading', function (AppLocale $appLocale): void {
    seedCatalogueAcrossExpansions();

    $headings = array_map(
        static fn (string $path): string => headedMetaOf($path)['heading'],
        databaseSitemapPaths($appLocale),
    );

    expect($headings)->toHaveCount(27)
        ->and(array_unique($headings))->toHaveCount(count($headings));
})->with([AppLocale::French, AppLocale::English]);
