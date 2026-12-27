<?php

declare(strict_types=1);

use App\Application\DTOs\CharacterProfileDTO;
use App\Application\Services\CharacterProfileService;
use App\Application\Services\PvpLeaderboardService;
use App\Application\Services\UserCharacterService;
use App\Models\WowMount;
use Mockery\Expectation;

// Freezes what search engines see on every indexed page type. A phase of the UX overhaul
// that changes one of these values must say why in its story, then update this file.

function seoBaseUrl(): string
{
    return rtrim((string) config('app.url'), '/');
}

function stubSeoDependencies(): void
{
    WowMount::factory()->count(3)->create(['category' => 'PVP', 'is_active' => true]);

    $auth = test()->mock(UserCharacterService::class);
    /** @var Expectation $authExp */
    $authExp = $auth->shouldReceive('isAuthenticated');
    $authExp->andReturnFalse();

    $profiles = test()->mock(CharacterProfileService::class);
    /** @var Expectation $profileExp */
    $profileExp = $profiles->shouldReceive('getProfile');
    $profileExp->andReturn(new CharacterProfileDTO(
        name: 'Thrall',
        realm: 'Hyjal',
        race: 'Orc',
        class: 'Chaman',
        classId: 7,
        level: 80,
        ilvl: 620,
        faction: 'Horde',
        avatarUrl: 'https://example.com/avatar.jpg',
        classIconUrl: 'https://example.com/class-icon.jpg',
        collections: [],
        mountsCount: 150,
        petsCount: 80,
    ));

    $leaderboard = test()->mock(PvpLeaderboardService::class);
    /** @var Expectation $bracketsExp */
    $bracketsExp = $leaderboard->shouldReceive('availableBrackets');
    $bracketsExp->andReturn([]);
    /** @var Expectation $boardExp */
    $boardExp = $leaderboard->shouldReceive('leaderboard');
    $boardExp->andReturn([
        'bracket' => '3v3',
        'label' => 'Arène 3c3',
        'seasonId' => 40,
        'entries' => [],
        'total' => 0,
        'currentPage' => 1,
        'lastPage' => 1,
        'unavailable' => false,
    ]);
}

dataset('indexed pages', [
    'home' => ['/', 'WowPlanet - Suivi de progression WoW en français', 'Suivez gratuitement votre personnage World of Warcraft en français : quêtes, hauts-faits, montures, mascottes, décorations et métiers face à la base du jeu.', '', true],
    'character sheet' => ['/character/hyjal/thrall', 'Thrall - Chaman 80 | Hyjal | WowPlanet', 'Thrall, Orc Chaman niveau 80 (ilvl 620) sur Hyjal (Horde). Consultez sa progression : quêtes, hauts-faits, montures et mascottes.', '/character/hyjal/thrall', true],
    'database index' => ['/base-de-donnees', 'Base de données WoW en français | WowPlanet', 'Base de données World of Warcraft gratuite et en français : montures, mascottes, hauts-faits, quêtes, décorations, garde-robe et métiers, avec lien Wowhead.', '/base-de-donnees', true],
    'database section' => ['/base-de-donnees/montures', 'Montures WoW — 3 montures | WowPlanet', "Les 3 montures de World of Warcraft en français, classées par catégorie avec source d'obtention et lien Wowhead pour chacune. Base de données gratuite.", '/base-de-donnees/montures', true],
    'database category' => ['/base-de-donnees/montures/pvp', 'Montures JcJ WoW — 3 montures | WowPlanet', "3 montures JcJ WoW en français. Source d'obtention, icône et lien Wowhead pour chaque monture.", '/base-de-donnees/montures/pvp', true],
    'pvp leaderboard' => ['/classements-pvp', 'Classements PvP WoW : arène 2c2, 3c3, mêlée solo | WowPlanet', 'Classements PvP officiels de World of Warcraft : arène 2c2 et 3c3, champs de bataille cotés, mêlée solo et blitz. Cotes de la saison en cours, mises à jour en direct.', '/classements-pvp', true],
    'faq' => ['/faq', 'FAQ - Questions fréquentes | WowPlanet', 'Réponses aux questions fréquentes sur WowPlanet : import de personnages, score compte, tâches quotidiennes et base de données WoW.', '/faq', true],
    'terms' => ['/cgu', "Conditions générales d'utilisation | WowPlanet", "Conditions générales d'utilisation de WowPlanet, site gratuit de suivi World of Warcraft : accès au service, propriété intellectuelle et données personnelles.", '/cgu', false],
    'privacy' => ['/privacy', 'Politique de confidentialité | WowPlanet', 'Politique de confidentialité et gestion des données personnelles sur WowPlanet.', '/privacy', false],
    'addons' => ['/addons', 'Addons WoW : MapTidy, WhatTodo, TankTruckReverse | WowPlanet', 'Découvrez MapTidy, WhatTodo et TankTruckReverse, les addons World of Warcraft développés par WowPlanet : filtrage des marqueurs de quêtes, liste de tâches à faire et bip de recul pour tanks.', '/addons', true],
]);

test('indexed page keeps its status and metadata', function (string $url, string $title, string $description, string $canonicalPath, bool $hasJsonLd): void {
    stubSeoDependencies();

    $response = $this->get($url)->assertOk();

    /** @var array{props: array{meta: array{title: string, description: string, canonicalUrl: string, jsonLd: ?string}}} $page */
    $page = $response->viewData('page');
    $meta = $page['props']['meta'];

    expect($meta['title'])->toBe($title)
        ->and($meta['description'])->toBe($description)
        ->and($meta['canonicalUrl'])->toBe(seoBaseUrl().$canonicalPath)
        ->and($meta['jsonLd'] !== null && $meta['jsonLd'] !== '')->toBe($hasJsonLd);
})->with('indexed pages');

test('robots.txt keeps its rules', function (): void {
    expect($this->get('/robots.txt')->getContent())->toBe(implode("\n", [
        'User-agent: *',
        'Allow: /',
        'Allow: /base-de-donnees/',
        'Allow: /classements-pvp/',
        'Disallow: /api/',
        'Disallow: /auth/',
        'Disallow: /admin',
        'Disallow: /my-characters',
        'Disallow: /my-score',
        'Disallow: /class-stats',
        '',
        'Sitemap: '.seoBaseUrl().'/sitemap.xml',
        '',
    ]));
});

/**
 * @return list<string>
 */
function sitemapLocations(string $xml): array
{
    preg_match_all('#<loc>([^<]+)</loc>#', $xml, $matches);

    return $matches[1];
}

test('sitemap index keeps listing the pages and database sitemaps', function (): void {
    archiveSuccessfulImport();

    expect(sitemapLocations((string) $this->get('/sitemap.xml')->getContent()))->toBe([
        seoBaseUrl().'/sitemap-pages.xml',
        seoBaseUrl().'/sitemap-database.xml',
    ]);
});

test('pages sitemap keeps its urls, each followed by its english version', function (): void {
    archiveSuccessfulImport();

    expect(sitemapLocations((string) $this->get('/sitemap-pages.xml')->getContent()))->toBe([
        seoBaseUrl(),
        seoBaseUrl().'/en',
        seoBaseUrl().'/privacy',
        seoBaseUrl().'/en/privacy',
        seoBaseUrl().'/cgu',
        seoBaseUrl().'/en/terms',
        seoBaseUrl().'/faq',
        seoBaseUrl().'/en/faq',
        seoBaseUrl().'/addons',
        seoBaseUrl().'/en/addons',
        seoBaseUrl().'/a-propos',
        seoBaseUrl().'/en/about',
        seoBaseUrl().'/classements-pvp',
        seoBaseUrl().'/en/pvp-leaderboards',
    ]);
});

test('database sitemap keeps its urls, each followed by its english version', function (): void {
    archiveSuccessfulImport();
    WowMount::factory()->count(5)->create(['category' => 'Volantes', 'is_active' => true]);

    expect(sitemapLocations((string) $this->get('/sitemap-database.xml')->getContent()))->toBe([
        seoBaseUrl().'/base-de-donnees',
        seoBaseUrl().'/en/database',
        seoBaseUrl().'/base-de-donnees/montures',
        seoBaseUrl().'/en/database/mounts',
        seoBaseUrl().'/base-de-donnees/hauts-faits',
        seoBaseUrl().'/en/database/achievements',
        seoBaseUrl().'/base-de-donnees/quetes',
        seoBaseUrl().'/en/database/quests',
        seoBaseUrl().'/base-de-donnees/mascottes',
        seoBaseUrl().'/en/database/pets',
        seoBaseUrl().'/base-de-donnees/decorations',
        seoBaseUrl().'/en/database/decor',
        seoBaseUrl().'/base-de-donnees/garde-robe',
        seoBaseUrl().'/en/database/appearances',
        seoBaseUrl().'/base-de-donnees/professions',
        seoBaseUrl().'/en/database/professions',
        seoBaseUrl().'/base-de-donnees/montures/volantes',
        seoBaseUrl().'/en/database/mounts/volantes',
    ]);
});

const SITEMAP_FROZEN_AT = '2026-10-12T08:00:00+00:00';

const SITEMAP_LAST_IMPORT = '2026-10-11T22:00:00+00:00';

const SITEMAP_START_OF_DAY = '2026-10-12T00:00:00+00:00';

const SITEMAP_PAGE_REVISION = '2026-11-22T00:00:00+00:00';

const SITEMAP_PRIVACY_REVISION = '2026-12-27T00:00:00+00:00';

const SITEMAP_URLSET_OPENING = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">';

// Indentation is the only thing a crawler does not read: everything else is compared.
function sitemapDocument(string $path): string
{
    return trim((string) preg_replace('/>\s+</', '><', (string) test()->get($path)->getContent()));
}

function sitemapUrl(string $path, string $lastModified, string $englishPath): string
{
    $alternates = sprintf(
        '<xhtml:link rel="alternate" hreflang="fr" href="%1$s" /><xhtml:link rel="alternate" hreflang="en" href="%2$s" /><xhtml:link rel="alternate" hreflang="x-default" href="%1$s" />',
        seoBaseUrl().$path,
        seoBaseUrl().$englishPath,
    );

    return implode('', array_map(static fn (string $location): string => sprintf(
        '<url><loc>%s</loc>%s<lastmod>%s</lastmod></url>',
        seoBaseUrl().$location,
        $alternates,
        $lastModified,
    ), [$path, $englishPath]));
}

function sitemapIndexEntry(string $path, string $lastModified): string
{
    return sprintf('<sitemap><loc>%s</loc><lastmod>%s</lastmod></sitemap>', seoBaseUrl().$path, $lastModified);
}

test('sitemap index keeps its whole document', function (): void {
    $this->travelTo(SITEMAP_FROZEN_AT);
    archiveSuccessfulImport(SITEMAP_LAST_IMPORT);

    expect(sitemapDocument('/sitemap.xml'))->toBe(
        '<?xml version="1.0" encoding="UTF-8"?>'
        .'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
        .sitemapIndexEntry('/sitemap-pages.xml', SITEMAP_PRIVACY_REVISION)
        .sitemapIndexEntry('/sitemap-database.xml', SITEMAP_LAST_IMPORT)
        .'</sitemapindex>'
    );
});

test('pages sitemap keeps its whole document', function (): void {
    $this->travelTo(SITEMAP_FROZEN_AT);
    archiveSuccessfulImport(SITEMAP_LAST_IMPORT);

    expect(sitemapDocument('/sitemap-pages.xml'))->toBe(
        '<?xml version="1.0" encoding="UTF-8"?>'
        .SITEMAP_URLSET_OPENING
        .sitemapUrl('', SITEMAP_LAST_IMPORT, '/en')
        .sitemapUrl('/privacy', SITEMAP_PRIVACY_REVISION, '/en/privacy')
        .sitemapUrl('/cgu', SITEMAP_PAGE_REVISION, '/en/terms')
        .sitemapUrl('/faq', SITEMAP_LAST_IMPORT, '/en/faq')
        .sitemapUrl('/addons', SITEMAP_PAGE_REVISION, '/en/addons')
        .sitemapUrl('/a-propos', SITEMAP_LAST_IMPORT, '/en/about')
        .sitemapUrl('/classements-pvp', SITEMAP_START_OF_DAY, '/en/pvp-leaderboards')
        .'</urlset>'
    );
});

test('database sitemap keeps its whole document', function (): void {
    $this->travelTo(SITEMAP_FROZEN_AT);
    archiveSuccessfulImport(SITEMAP_LAST_IMPORT);
    WowMount::factory()->count(5)->create(['category' => 'Volantes', 'is_active' => true]);

    $paths = [
        '' => '', '/montures' => '/mounts', '/hauts-faits' => '/achievements', '/quetes' => '/quests', '/mascottes' => '/pets',
        '/decorations' => '/decor', '/garde-robe' => '/appearances', '/professions' => '/professions', '/montures/volantes' => '/mounts/volantes',
    ];

    expect(sitemapDocument('/sitemap-database.xml'))->toBe(
        '<?xml version="1.0" encoding="UTF-8"?>'
        .SITEMAP_URLSET_OPENING
        .implode('', array_map(
            static fn (string $path, string $englishPath): string => sitemapUrl('/base-de-donnees'.$path, SITEMAP_LAST_IMPORT, '/en/database'.$englishPath),
            array_keys($paths),
            $paths,
        ))
        .'</urlset>'
    );
});

test('sitemaps keep their status and content type', function (string $path): void {
    archiveSuccessfulImport();

    $this->get($path)
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
})->with(['/sitemap.xml', '/sitemap-pages.xml', '/sitemap-database.xml']);
