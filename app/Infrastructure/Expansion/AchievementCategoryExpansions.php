<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion;

use App\Infrastructure\Blizzard\ExpansionTierMatcher;

/**
 * The expansion of each achievement category, from its own name or from its nearest named
 * ancestor. A category that names none is left out.
 */
final class AchievementCategoryExpansions
{
    /**
     * @param  array<int, string>  $names
     * @param  array<int, int>  $parents
     * @return array<int, int>
     */
    public static function of(array $names, array $parents): array
    {
        $expansions = [];

        foreach (array_keys($names) as $category) {
            $expansion = self::nearest($category, $names, $parents);

            if ($expansion !== null) {
                $expansions[$category] = $expansion;
            }
        }

        return $expansions;
    }

    /**
     * @param  array<int, string>  $names
     * @param  array<int, int>  $parents
     */
    private static function nearest(int $category, array $names, array $parents): ?int
    {
        if (! isset($names[$category])) {
            return null;
        }

        $expansion = ExpansionTierMatcher::match($names[$category]);

        if ($expansion !== null || ! isset($parents[$category])) {
            return $expansion;
        }

        // Each name is only visited once: a hierarchy that loops runs out of names.
        return self::nearest($parents[$category], array_diff_key($names, [$category => true]), $parents);
    }
}
