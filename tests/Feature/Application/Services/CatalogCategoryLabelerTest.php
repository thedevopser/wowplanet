<?php

declare(strict_types=1);

use App\Application\Services\CatalogCategoryLabeler;
use App\Domain\Services\CatalogCategoryLabels;
use App\Domain\ValueObjects\CatalogCollection;
use Illuminate\Support\Facades\App;
use Mockery\MockInterface;
use Psr\Log\LoggerInterface;

/**
 * @return array{0: CatalogCategoryLabeler, 1: MockInterface&LoggerInterface}
 */
function labelerWithSpyLogger(): array
{
    $logger = Mockery::spy(LoggerInterface::class);

    return [new CatalogCategoryLabeler(new CatalogCategoryLabels, $logger), $logger];
}

test('a known category is named in the language of the page', function (string $locale, string $label): void {
    App::setLocale($locale);
    [$labeler] = labelerWithSpyLogger();

    expect($labeler->label(CatalogCollection::Pets, 'Past Limited Time'))->toBe($label);
})->with([
    ['fr', 'Anciennes offres limitées'],
    ['en', 'Past Limited Time'],
]);

test('an unknown category falls back on an explicit generic label and is logged', function (): void {
    App::setLocale('fr');
    [$labeler, $logger] = labelerWithSpyLogger();

    expect($labeler->label(CatalogCollection::Mounts, 'Brand New Category'))->toBe('Catégorie non répertoriée');

    $logger->shouldHaveReceived('warning')->once()->with(
        'Catalog category without a label',
        ['collection' => 'mounts', 'category' => 'Brand New Category'],
    );
});

test('a known category is not logged', function (): void {
    [$labeler, $logger] = labelerWithSpyLogger();

    $labeler->label(CatalogCollection::Appearances, 'CHEST');

    $logger->shouldNotHaveReceived('warning');
});

test('every category of the curated taxonomy has a french and an english label', function (string $locale): void {
    App::setLocale($locale);
    [$labeler, $logger] = labelerWithSpyLogger();
    $collections = ['mount' => CatalogCollection::Mounts, 'pet' => CatalogCollection::Pets, 'decor' => CatalogCollection::Decors];

    $handle = fopen(base_path('database/data/collection_taxonomy.csv'), 'r');
    fgetcsv($handle, escape: '');
    $labels = [];
    while (($row = fgetcsv($handle, escape: '')) !== false) {
        if ($row[2] !== '') {
            $labels[] = $labeler->label($collections[$row[0]], $row[2]);
        }
    }

    fclose($handle);

    expect($labels)->not->toBeEmpty()
        ->each->not->toStartWith('seo.');
    $logger->shouldNotHaveReceived('warning');
})->with(['fr', 'en']);
