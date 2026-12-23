<?php

declare(strict_types=1);

use App\Domain\ValueObjects\ScoreWeights;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @return array<string, mixed>
 */
function aboutJsonLdOf(string $path): array
{
    /** @var array{props: array{meta: array{jsonLd: string}}} $page */
    $page = test()->get($path)->assertOk()->viewData('page');

    /** @var array<string, mixed> $jsonLd */
    $jsonLd = json_decode($page['props']['meta']['jsonLd'], true, flags: JSON_THROW_ON_ERROR);

    return $jsonLd;
}

/**
 * @return array<string, string>
 */
function aboutHreflangLinksOf(string $path): array
{
    preg_match_all('/<link rel="alternate" hreflang="([^"]+)" href="([^"]+)">/', (string) test()->get($path)->getContent(), $matches, PREG_SET_ORDER);

    return array_column($matches, 2, 1);
}

test('the about page is served in both languages', function (string $path, string $locale): void {
    $this->get($path)->assertOk()->assertInertia(fn (Assert $assert): Assert => $assert
        ->component('AboutPage')
        ->where('locale', $locale)
    );
})->with([
    'french' => ['/a-propos', 'fr'],
    'english' => ['/en/about', 'en'],
]);

test('the about page lists the dimensions of the score with the weights the score applies', function (): void {
    $expected = array_map(
        static fn (string $dimension, float $weight): array => ['dimension' => $dimension, 'weight' => $weight],
        array_keys(ScoreWeights::WEIGHTS),
        ScoreWeights::WEIGHTS,
    );

    $this->get('/a-propos')->assertInertia(fn (Assert $assert): Assert => $assert
        ->where('scoreWeights', $expected)
    );
});

test('the about page dates the database from the last successful import', function (): void {
    archiveSuccessfulImport('2026-12-10 10:15:00');

    $this->get('/a-propos')->assertInertia(fn (Assert $assert): Assert => $assert
        ->where('lastImport', '2026-12-10T10:15:00+00:00')
    );
});

test('the about page keeps quiet about the synchronisation date before any successful import', function (): void {
    $this->get('/a-propos')->assertInertia(fn (Assert $assert): Assert => $assert
        ->where('lastImport', null)
    );
});

test('the about page carries its own title, description and canonical url in each language', function (string $path, string $title): void {
    $this->get($path)->assertInertia(fn (Assert $assert): Assert => $assert
        ->where('meta.title', $title)
        ->where('meta.canonicalUrl', url($path))
        ->where('meta.ogUrl', url($path))
        ->where('meta.description', fn (string $description): bool => mb_strlen($description) >= 120 && mb_strlen($description) <= 160)
    );
})->with([
    'french' => ['/a-propos', 'À propos : éditeur, sources des données et score | WowPlanet'],
    'english' => ['/en/about', 'About: publisher, data sources and score | WowPlanet'],
]);

test('the about page announces both language versions to search engines', function (string $path): void {
    expect(aboutHreflangLinksOf($path))->toBe([
        'fr' => url('/a-propos'),
        'en' => url('/en/about'),
        'x-default' => url('/a-propos'),
    ]);
})->with(['/a-propos', '/en/about']);

test('the about page describes the organization announced by the home page', function (string $path, string $home, string $crumb): void {
    $jsonLd = aboutJsonLdOf($path);
    $organization = aboutJsonLdOf($home)['@graph'][0];

    expect($jsonLd['@type'])->toBe('AboutPage')
        ->and($jsonLd['@id'])->toBe(url($path).'#webpage')
        ->and($jsonLd['url'])->toBe(url($path))
        ->and($jsonLd['about'])->toBe(['@id' => $organization['@id']])
        ->and($jsonLd['isPartOf'])->toBe(['@id' => rtrim((string) config('app.url'), '/').'/#website'])
        ->and($jsonLd['breadcrumb']['itemListElement'])->toBe([
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'WowPlanet', 'item' => url($home)],
            ['@type' => 'ListItem', 'position' => 2, 'name' => $crumb, 'item' => url($path)],
        ]);
})->with([
    'french' => ['/a-propos', '/', 'À propos'],
    'english' => ['/en/about', '/en', 'About'],
]);
