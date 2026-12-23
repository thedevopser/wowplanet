<?php

declare(strict_types=1);

use App\Application\Seo\StructuredData;

const STRUCTURED_DATA_SITE_URL = 'https://wowplanet.fr';

test('organization and website ids are anchored on the site root', function (): void {
    expect(StructuredData::organizationId(STRUCTURED_DATA_SITE_URL))->toBe('https://wowplanet.fr/#organization')
        ->and(StructuredData::websiteId(STRUCTURED_DATA_SITE_URL))->toBe('https://wowplanet.fr/#website');
});

test('an entity id refuses a site url that is not absolute', function (string $siteUrl): void {
    StructuredData::organizationId($siteUrl);
})->with(['empty' => [''], 'relative' => ['/']])->throws(InvalidArgumentException::class);

test('an entity id refuses a site url ending with a slash', function (): void {
    StructuredData::websiteId(STRUCTURED_DATA_SITE_URL.'/');
})->throws(InvalidArgumentException::class);

test('home graph links website and web application to the organization', function (): void {
    $graph = StructuredData::homeGraph(STRUCTURED_DATA_SITE_URL, 'fr', 'Suivez vos personnages.');

    [$organization, $website, $application] = $graph['@graph'];

    expect($graph['@context'])->toBe('https://schema.org')
        ->and($organization)->toBe([
            '@type' => 'Organization',
            '@id' => 'https://wowplanet.fr/#organization',
            'name' => 'WowPlanet',
            'url' => STRUCTURED_DATA_SITE_URL,
        ])
        ->and($website)->toBe([
            '@type' => 'WebSite',
            '@id' => 'https://wowplanet.fr/#website',
            'name' => 'WowPlanet',
            'url' => STRUCTURED_DATA_SITE_URL,
            'inLanguage' => 'fr',
            'publisher' => ['@id' => 'https://wowplanet.fr/#organization'],
        ])
        ->and($application['@type'])->toBe('WebApplication')
        ->and($application['@id'])->toBe('https://wowplanet.fr/#webapp')
        ->and($application['description'])->toBe('Suivez vos personnages.')
        ->and($application['inLanguage'])->toBe('fr')
        ->and($application['isAccessibleForFree'])->toBeTrue()
        ->and($application['offers'])->toBe(['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'EUR'])
        ->and($application['publisher'])->toBe(['@id' => 'https://wowplanet.fr/#organization']);
});

test('home graph publishes no unconfirmed property', function (): void {
    $encoded = StructuredData::encode(StructuredData::homeGraph(STRUCTURED_DATA_SITE_URL, 'fr', 'Description'));

    expect($encoded)->not->toContain('"logo"')
        ->not->toContain('"sameAs"')
        ->not->toContain('SearchAction')
        ->not->toContain('potentialAction');
});

test('breadcrumb numbers its items from one in the given order', function (): void {
    expect(StructuredData::breadcrumb([
        ['name' => 'WowPlanet', 'url' => STRUCTURED_DATA_SITE_URL],
        ['name' => 'Addons', 'url' => STRUCTURED_DATA_SITE_URL.'/addons'],
    ]))->toBe([
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'WowPlanet', 'item' => STRUCTURED_DATA_SITE_URL],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Addons', 'item' => STRUCTURED_DATA_SITE_URL.'/addons'],
        ],
    ]);
});

test('breadcrumb refuses an empty trail', function (): void {
    StructuredData::breadcrumb([]);
})->throws(InvalidArgumentException::class);

test('web page is identified by its url and belongs to the website', function (): void {
    $breadcrumb = StructuredData::breadcrumb([['name' => 'WowPlanet', 'url' => STRUCTURED_DATA_SITE_URL]]);

    expect(StructuredData::webPage(STRUCTURED_DATA_SITE_URL, STRUCTURED_DATA_SITE_URL.'/addons', 'Addons WoW | WowPlanet', 'en', $breadcrumb))->toBe([
        '@context' => 'https://schema.org',
        '@type' => 'WebPage',
        '@id' => 'https://wowplanet.fr/addons#webpage',
        'name' => 'Addons WoW | WowPlanet',
        'url' => 'https://wowplanet.fr/addons',
        'inLanguage' => 'en',
        'isPartOf' => ['@id' => 'https://wowplanet.fr/#website'],
        'breadcrumb' => $breadcrumb,
    ]);
});

test('about page describes the organization of the home page, within the website', function (): void {
    $breadcrumb = StructuredData::breadcrumb([['name' => 'WowPlanet', 'url' => STRUCTURED_DATA_SITE_URL]]);

    expect(StructuredData::aboutPage(STRUCTURED_DATA_SITE_URL, STRUCTURED_DATA_SITE_URL.'/a-propos', 'À propos | WowPlanet', 'fr', $breadcrumb))->toBe([
        '@context' => 'https://schema.org',
        '@type' => 'AboutPage',
        '@id' => 'https://wowplanet.fr/a-propos#webpage',
        'name' => 'À propos | WowPlanet',
        'url' => 'https://wowplanet.fr/a-propos',
        'inLanguage' => 'fr',
        'isPartOf' => ['@id' => 'https://wowplanet.fr/#website'],
        'breadcrumb' => $breadcrumb,
        'about' => ['@id' => 'https://wowplanet.fr/#organization'],
    ]);
});

test('profile page describes the character as a person within the website', function (): void {
    $breadcrumb = StructuredData::breadcrumb([['name' => 'Thrall', 'url' => STRUCTURED_DATA_SITE_URL.'/character/hyjal/thrall']]);

    $profile = StructuredData::profilePage(
        STRUCTURED_DATA_SITE_URL,
        STRUCTURED_DATA_SITE_URL.'/character/hyjal/thrall',
        'fr',
        ['name' => 'Thrall', 'description' => 'Orc Chaman niveau 80 sur Hyjal', 'image' => null],
        $breadcrumb,
    );

    expect($profile)->toBe([
        '@context' => 'https://schema.org',
        '@type' => 'ProfilePage',
        'name' => 'Thrall - WowPlanet',
        'url' => 'https://wowplanet.fr/character/hyjal/thrall',
        'inLanguage' => 'fr',
        'mainEntity' => ['@type' => 'Person', 'name' => 'Thrall', 'description' => 'Orc Chaman niveau 80 sur Hyjal', 'image' => null],
        'isPartOf' => ['@id' => 'https://wowplanet.fr/#website'],
        'about' => ['@type' => 'VideoGame', 'name' => 'World of Warcraft', 'gamePlatform' => 'PC'],
        'breadcrumb' => $breadcrumb,
    ]);
});

test('encode keeps slashes and accents readable and escapes tags', function (): void {
    $breadcrumb = StructuredData::breadcrumb([['name' => 'Quêtes </script>', 'url' => STRUCTURED_DATA_SITE_URL]]);

    expect(StructuredData::encode(StructuredData::webPage(STRUCTURED_DATA_SITE_URL, STRUCTURED_DATA_SITE_URL, 'Quêtes', 'fr', $breadcrumb)))
        ->toContain('"url":"https://wowplanet.fr"')
        ->toContain('"name":"Quêtes \\u003C/script\\u003E"');
});
