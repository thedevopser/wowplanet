<?php

declare(strict_types=1);

use App\Infrastructure\Blizzard\AchievementTaxonomy;
use App\Infrastructure\Blizzard\Responses\AchievementCategoryDocument;

/**
 * @param  array<int, string>  $achievements
 */
function category(int $id, string $name, ?int $parentId, array $achievements): AchievementCategoryDocument
{
    return new AchievementCategoryDocument($id, $name, $parentId, $achievements);
}

test('an achievement carries the name of its root category', function (): void {
    $placements = collect(AchievementTaxonomy::fromCategories([
        category(96, 'Quêtes', null, [504 => '100 quêtes achevées']),
        category(15547, 'Midnight', 96, []),
        category(99001, 'Première aile', 15547, [41802 => 'Reprise des Chants éternels']),
    ])->placements())->keyBy('id');

    expect($placements[41802]->name)->toBe('Reprise des Chants éternels')
        ->and($placements[41802]->categoryName)->toBe('Quêtes')
        ->and($placements[41802]->categoryId)->toBe(96)
        ->and($placements[504]->categoryName)->toBe('Quêtes');
});

test('a category whose parent is missing stands as its own root', function (): void {
    $achievementTaxonomy = AchievementTaxonomy::fromCategories([
        category(15547, 'Midnight', 96, [41802 => 'Reprise des Chants éternels']),
    ]);

    expect($achievementTaxonomy->placements()[0]->categoryName)->toBe('Midnight');
});

test('a parent cycle does not hang the walk up the tree', function (): void {
    $achievementTaxonomy = AchievementTaxonomy::fromCategories([
        category(1, 'Boucle A', 2, [10 => 'Tourne en rond']),
        category(2, 'Boucle B', 1, []),
    ]);

    expect($achievementTaxonomy->placements())->toHaveCount(1);
});

test('an achievement listed twice follows the category tied to an expansion, at any depth', function (array $datedBranch): void {
    $placements = AchievementTaxonomy::fromCategories([
        category(81, 'Tours de force', null, [9000 => 'Double']),
        category(168, 'Donjons et raids', null, []),
        ...$datedBranch,
    ])->placements();

    expect($placements)->toHaveCount(1)
        ->and($placements[0]->categoryName)->toBe('Donjons et raids');
})->with([
    'its own category' => [fn (): array => [category(15570, 'Raids de Midnight', 168, [9000 => 'Double'])]],
    'an ancestor' => [fn (): array => [category(15570, 'Raids de Midnight', 168, []), category(99001, 'Première aile', 15570, [9000 => 'Double'])]],
]);

test('a root named after an expansion gives no priority', function (): void {
    $placements = AchievementTaxonomy::fromCategories([
        category(81, 'Tours de force', null, [9000 => 'Double']),
        category(15547, 'Midnight', null, [9000 => 'Double']),
    ])->placements();

    expect($placements[0]->categoryName)->toBe('Tours de force');
});

test('two placements no expansion tells apart of the same achievement are settled by the smallest category', function (): void {
    $achievementTaxonomy = AchievementTaxonomy::fromCategories([
        category(200, 'Seconde', null, [9000 => 'Double']),
        category(81, 'Première', null, [9000 => 'Double']),
    ]);

    expect($achievementTaxonomy->placements()[0]->categoryName)->toBe('Première');
});

test('no category at all is no placement at all', function (): void {
    expect(AchievementTaxonomy::fromCategories([])->placements())->toBe([]);
});
