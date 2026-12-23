<?php

declare(strict_types=1);

use App\Application\Import\NoSuccessfulImportException;
use App\Application\Services\DatabaseSeoService;
use App\Models\WowAchievement;
use App\Models\WowAppearance;
use App\Models\WowDecor;
use App\Models\WowMount;
use App\Models\WowPet;
use App\Models\WowProfession;
use App\Models\WowQuest;
use App\Models\WowRecipe;

function seoKeys(): array
{
    return ['title', 'description', 'ogTitle', 'ogDescription', 'ogImage', 'ogUrl', 'ogType', 'canonicalUrl', 'jsonLd'];
}

test('it returns index meta without any counter in its description', function (): void {
    WowMount::factory()->count(2)->create();
    WowAchievement::factory()->count(3)->create();
    WowQuest::factory()->count(4)->create();
    WowPet::factory()->count(1)->create();
    WowDecor::factory()->count(5)->create();
    $profession = WowProfession::factory()->create();
    WowRecipe::factory()->count(2)->create(['profession_id' => $profession->id]);

    $databaseSeoService = resolve(DatabaseSeoService::class);
    $meta = $databaseSeoService->getIndexMeta();

    expect($meta)->toHaveKeys(seoKeys())
        ->and($meta['title'])->toContain('WowPlanet')
        ->and($meta['description'])->not->toMatch('/\d/')
        ->and($meta['jsonLd'])->toBeString();

    $jsonLd = json_decode((string) $meta['jsonLd'], true);
    expect($jsonLd)->toBeArray()
        ->and($jsonLd['@context'])->toBe('https://schema.org')
        ->and($jsonLd['@type'])->toBe('CollectionPage');
});

test('it returns mounts meta', function (): void {
    WowMount::factory()->count(3)->create(['category' => 'Volantes']);

    $databaseSeoService = resolve(DatabaseSeoService::class);
    $meta = $databaseSeoService->getMountsMeta(null);

    expect($meta)->toHaveKeys(seoKeys())
        ->and($meta['title'])->toContain('Montures')
        ->and($meta['title'])->toContain('3')
        ->and($meta['canonicalUrl'])->toContain('/base-de-donnees/montures');
});

test('it returns mounts meta filtered by category', function (): void {
    WowMount::factory()->count(2)->create(['category' => 'PVP']);
    WowMount::factory()->create(['category' => 'Racial']);

    $databaseSeoService = resolve(DatabaseSeoService::class);
    $meta = $databaseSeoService->getMountsMeta('pvp');

    expect($meta)->toHaveKeys(seoKeys())
        ->and($meta['title'])->toContain('JcJ')
        ->and($meta['description'])->toContain('2')
        ->and($meta['canonicalUrl'])->toContain('/base-de-donnees/montures/pvp');
});

test('it returns achievements meta', function (): void {
    WowAchievement::factory()->count(5)->create(['expansion_id' => 10]);

    $databaseSeoService = resolve(DatabaseSeoService::class);
    $meta = $databaseSeoService->getAchievementsMeta('the-war-within');

    expect($meta)->toHaveKeys(seoKeys())
        ->and($meta['title'])->toContain('The War Within')
        ->and($meta['description'])->toContain('5')
        ->and($meta['canonicalUrl'])->toContain('/base-de-donnees/hauts-faits/the-war-within');
});

test('it returns quests meta by expansion', function (): void {
    WowQuest::factory()->count(3)->create([
        'expansion_id' => 10,
        'zone_name' => 'Dornogal',
    ]);

    $databaseSeoService = resolve(DatabaseSeoService::class);
    $meta = $databaseSeoService->getQuestsMeta('the-war-within');

    expect($meta)->toHaveKeys(seoKeys())
        ->and($meta['title'])->toContain('The War Within')
        ->and($meta['description'])->toContain('3')
        ->and($meta['canonicalUrl'])->toContain('/base-de-donnees/quetes/the-war-within');
});

test('it returns pets meta', function (): void {
    WowPet::factory()->count(4)->create(['category' => 'Aquatique']);

    $databaseSeoService = resolve(DatabaseSeoService::class);
    $meta = $databaseSeoService->getPetsMeta(null);

    expect($meta)->toHaveKeys(seoKeys())
        ->and($meta['title'])->toContain('Mascottes')
        ->and($meta['title'])->toContain('4')
        ->and($meta['canonicalUrl'])->toContain('/base-de-donnees/mascottes');
});

test('it returns decors meta', function (): void {
    WowDecor::factory()->count(6)->create(['category' => 'Meubles']);

    $databaseSeoService = resolve(DatabaseSeoService::class);
    $meta = $databaseSeoService->getDecorsMeta(null);

    expect($meta)->toHaveKeys(seoKeys())
        ->and($meta['title'])->toContain('corations')
        ->and($meta['title'])->toContain('6')
        ->and($meta['canonicalUrl'])->toContain('/base-de-donnees/decorations');
});

test('it returns professions meta', function (): void {
    $profession = WowProfession::factory()->create(['name_fr' => 'Forge']);
    WowRecipe::factory()->count(10)->create(['profession_id' => $profession->id]);

    $databaseSeoService = resolve(DatabaseSeoService::class);
    $meta = $databaseSeoService->getProfessionsMeta('forge');

    expect($meta)->toHaveKeys(seoKeys())
        ->and($meta['title'])->toContain('Forge')
        ->and($meta['title'])->toContain('10')
        ->and($meta['canonicalUrl'])->toContain('/base-de-donnees/professions/forge');
});

test('it returns appearances meta', function (): void {
    WowAppearance::factory()->count(7)->create(['slot' => 'HEAD', 'is_active' => true]);

    $databaseSeoService = resolve(DatabaseSeoService::class);
    $meta = $databaseSeoService->getAppearancesMeta(null);

    expect($meta)->toHaveKeys(seoKeys())
        ->and($meta['title'])->toContain('Transmogrification')
        ->and($meta['title'])->toContain('7')
        ->and($meta['canonicalUrl'])->toContain('/base-de-donnees/garde-robe');
});

test('it returns appearances meta filtered by slot', function (): void {
    WowAppearance::factory()->count(2)->create(['slot' => 'HEAD', 'is_active' => true]);
    WowAppearance::factory()->create(['slot' => 'WEAPON', 'is_active' => true]);

    $databaseSeoService = resolve(DatabaseSeoService::class);
    $meta = $databaseSeoService->getAppearancesMeta('head');

    expect($meta)->toHaveKeys(seoKeys())
        ->and($meta['description'])->toContain('2')
        ->and($meta['canonicalUrl'])->toContain('/base-de-donnees/garde-robe/head');
});

test('it returns null appearances meta for empty slot', function (): void {
    WowAppearance::factory()->create(['slot' => 'HEAD', 'is_active' => true]);

    $databaseSeoService = resolve(DatabaseSeoService::class);

    expect($databaseSeoService->getAppearancesMeta('inexistant'))->toBeNull();
});

test('it builds valid JSON-LD', function (): void {
    WowMount::factory()->create();

    $databaseSeoService = resolve(DatabaseSeoService::class);
    $meta = $databaseSeoService->getIndexMeta();

    $jsonLd = json_decode((string) $meta['jsonLd'], true);
    expect($jsonLd)->toBeArray()
        ->and($jsonLd)->toHaveKey('@context', 'https://schema.org')
        ->and($jsonLd)->toHaveKey('@type', 'CollectionPage')
        ->and($jsonLd)->toHaveKey('name')
        ->and($jsonLd)->toHaveKey('url')
        ->and($jsonLd)->toHaveKey('inLanguage', 'fr')
        ->and($jsonLd)->toHaveKey('breadcrumb')
        ->and($jsonLd)->toHaveKey('isPartOf');

    expect($jsonLd['breadcrumb']['@type'])->toBe('BreadcrumbList');
});

/**
 * @return list<string>
 */
function sitemapUrls(): array
{
    return resolve(DatabaseSeoService::class)->getSitemapUrls();
}

test('the sitemap always lists the eight section pages, even on an empty catalogue', function (): void {
    config(['app.url' => 'https://wowplanet.test/']);

    expect(sitemapUrls())->toBe([
        'https://wowplanet.test/base-de-donnees',
        'https://wowplanet.test/base-de-donnees/montures',
        'https://wowplanet.test/base-de-donnees/hauts-faits',
        'https://wowplanet.test/base-de-donnees/quetes',
        'https://wowplanet.test/base-de-donnees/mascottes',
        'https://wowplanet.test/base-de-donnees/decorations',
        'https://wowplanet.test/base-de-donnees/garde-robe',
        'https://wowplanet.test/base-de-donnees/professions',
    ]);
});

test('the sitemap lists each active category of mounts, pets and decors once', function (): void {
    config(['app.url' => 'https://wowplanet.test']);
    WowMount::factory()->count(6)->create(['category' => 'Volantes']);
    WowMount::factory()->count(5)->create(['category' => 'Terrestres']);
    WowPet::factory()->count(5)->create(['category' => 'Dragon']);
    WowDecor::factory()->count(5)->create(['category' => 'Mobilier']);

    expect(sitemapUrls())
        ->toContain('https://wowplanet.test/base-de-donnees/montures/volantes')
        ->toContain('https://wowplanet.test/base-de-donnees/montures/terrestres')
        ->toContain('https://wowplanet.test/base-de-donnees/mascottes/dragon')
        ->toContain('https://wowplanet.test/base-de-donnees/decorations/mobilier')
        ->and(array_count_values(sitemapUrls())['https://wowplanet.test/base-de-donnees/montures/volantes'])->toBe(1);
});

test('the sitemap leaves out inactive entries and entries without category', function (): void {
    config(['app.url' => 'https://wowplanet.test']);
    WowMount::factory()->create(['category' => 'Retirées', 'is_active' => false]);
    WowMount::factory()->create(['category' => null]);
    WowPet::factory()->create(['category' => 'Disparues', 'is_active' => false]);
    WowDecor::factory()->create(['category' => 'Oubliées', 'is_active' => false]);
    WowAppearance::factory()->create(['slot' => 'HEAD', 'is_active' => false]);
    WowProfession::factory()->create(['name_fr' => 'Alchimie', 'is_active' => false]);

    expect(sitemapUrls())->toHaveCount(8);
});

test('the sitemap lists each active wardrobe slot and each active profession', function (): void {
    config(['app.url' => 'https://wowplanet.test']);
    WowAppearance::factory()->count(5)->create(['slot' => 'HEAD']);
    WowAppearance::factory()->count(5)->create(['slot' => 'CLOAK']);
    $profession = WowProfession::factory()->create(['name_fr' => 'Couture']);
    WowRecipe::factory()->count(5)->create(['profession_id' => $profession->id]);

    expect(sitemapUrls())
        ->toContain('https://wowplanet.test/base-de-donnees/garde-robe/head')
        ->toContain('https://wowplanet.test/base-de-donnees/garde-robe/cloak')
        ->toContain('https://wowplanet.test/base-de-donnees/professions/couture');
});

test('an expansion page is listed only for the collections that have active content in it', function (): void {
    config(['app.url' => 'https://wowplanet.test']);
    WowAchievement::factory()->count(5)->create(['expansion_id' => 6]);
    WowQuest::factory()->count(5)->create(['expansion_id' => 10]);
    WowAchievement::factory()->create(['expansion_id' => 2, 'is_active' => false]);
    WowQuest::factory()->create(['expansion_id' => 2, 'is_active' => false]);

    $expansionUrls = array_values(array_filter(
        sitemapUrls(),
        fn (string $url): bool => (bool) preg_match('#/(hauts-faits|quetes)/#', $url),
    ));

    expect($expansionUrls)->toBe([
        'https://wowplanet.test/base-de-donnees/hauts-faits/legion',
        'https://wowplanet.test/base-de-donnees/quetes/the-war-within',
    ]);
});

test('each category page of the sitemap resolves back to its own category, accents and apostrophes included', function (): void {
    config(['app.url' => 'https://wowplanet.test']);
    WowMount::factory()->count(6)->create(['category' => 'Élémentaire']);
    WowMount::factory()->count(5)->create(['category' => 'Volantes']);
    WowPet::factory()->count(5)->create(['category' => "Dragon d'Azur"]);

    $databaseSeoService = resolve(DatabaseSeoService::class);
    $slugOf = fn (string $prefix): array => array_values(array_map(
        fn (string $url): string => substr($url, strlen($prefix)),
        array_filter(sitemapUrls(), fn (string $url): bool => str_starts_with($url, $prefix)),
    ));

    $mountSlugs = $slugOf('https://wowplanet.test/base-de-donnees/montures/');
    $petSlugs = $slugOf('https://wowplanet.test/base-de-donnees/mascottes/');

    expect($mountSlugs)->toHaveCount(2)
        ->and($petSlugs)->toHaveCount(1)
        ->and(array_map(fn (string $slug): ?string => $databaseSeoService->getMountsMeta($slug)['title'] ?? null, $mountSlugs))
        ->toEqualCanonicalizing([
            'Montures Catégorie non répertoriée WoW — 6 montures | WowPlanet',
            'Montures Catégorie non répertoriée WoW — 5 montures | WowPlanet',
        ])
        ->and($databaseSeoService->getPetsMeta($petSlugs[0])['title'] ?? null)->toContain('— 5 mascottes');
});

test('the rendered sitemap holds every listed page and is served from cache afterwards', function (): void {
    config(['app.url' => 'https://wowplanet.test']);
    archiveSuccessfulImport();
    WowMount::factory()->count(5)->create(['category' => 'Volantes']);
    $databaseSeoService = resolve(DatabaseSeoService::class);

    $xml = $databaseSeoService->generateSitemap();
    WowMount::factory()->create(['category' => 'Terrestres']);

    expect($xml)->toContain('<loc>https://wowplanet.test/base-de-donnees/montures/volantes</loc>')
        ->toContain('<loc>https://wowplanet.test/en/database/mounts/volantes</loc>')
        ->and(substr_count($xml, '<url>'))->toBe(18)
        ->and($databaseSeoService->generateSitemap())->toBe($xml);
});

test('every page of the database sitemap is dated by the last successful import, not by its generation', function (): void {
    $this->travelTo('2026-12-23 17:42:10');
    archiveSuccessfulImport('2026-12-20 06:30:00');
    WowMount::factory()->create(['category' => 'Volantes']);

    $xml = resolve(DatabaseSeoService::class)->generateSitemap();

    expect(substr_count($xml, '<lastmod>2026-12-20T06:30:00+00:00</lastmod>'))->toBe(substr_count($xml, '<url>'))
        ->and($xml)->not->toContain('2026-12-23');
});

test('the database sitemap announces neither priority nor change frequency nor the image, video and news namespaces', function (): void {
    archiveSuccessfulImport();

    $xml = resolve(DatabaseSeoService::class)->generateSitemap();

    expect($xml)->not->toContain('<priority>')
        ->not->toContain('<changefreq>')
        ->not->toContain('xmlns:image')
        ->not->toContain('xmlns:video')
        ->not->toContain('xmlns:news');
});

test('the database sitemap is not generated, nor cached, before any import has completed', function (): void {
    $databaseSeoService = resolve(DatabaseSeoService::class);

    expect(fn (): string => $databaseSeoService->generateSitemap())->toThrow(NoSuccessfulImportException::class);

    archiveSuccessfulImport();

    expect($databaseSeoService->generateSitemap())->toContain('<urlset');
});

test('a profession without any active recipe is left out of the sitemap and the counts', function (): void {
    config(['app.url' => 'https://wowplanet.test']);
    $listed = WowProfession::factory()->create(['name_fr' => 'Forge']);
    WowRecipe::factory()->count(3)->create(['profession_id' => $listed->id]);
    $empty = WowProfession::factory()->create(['name_fr' => 'Archeologie']);
    WowRecipe::factory()->create(['profession_id' => $empty->id, 'is_active' => false]);

    $databaseSeoService = resolve(DatabaseSeoService::class);

    expect(sitemapUrls())->not->toContain('https://wowplanet.test/base-de-donnees/professions/archeologie')
        ->and($databaseSeoService->getProfessionsMeta('archeologie'))->toBeNull()
        ->and($databaseSeoService->getProfessionsMeta(null)['title'])->toContain('1 métiers');
});
