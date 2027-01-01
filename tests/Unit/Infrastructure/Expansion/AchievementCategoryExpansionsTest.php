<?php

declare(strict_types=1);

use App\Infrastructure\Expansion\AchievementCategoryExpansions;

test('a category takes the expansion of its name, or of its nearest named ancestor', function (): void {
    $names = [96 => 'Quests', 15220 => 'Draenor', 15303 => 'Garrison', 15252 => 'Legion', 14822 => 'Lich King Raid', 95 => 'Player vs. Player'];
    $parents = [96 => -1, 15220 => 96, 15303 => 15220, 15252 => 15220, 14822 => 15252, 95 => -1];

    expect(AchievementCategoryExpansions::of($names, $parents))->toBe([15220 => 5, 15303 => 5, 15252 => 6, 14822 => 2]);
});

test('a hierarchy that loops or names an unknown parent does not hold the build', function (): void {
    expect(AchievementCategoryExpansions::of([1 => 'One', 2 => 'Two', 3 => 'Three'], [1 => 2, 2 => 1, 3 => 404]))->toBe([]);
});
