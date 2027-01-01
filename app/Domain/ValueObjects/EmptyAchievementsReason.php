<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

use InvalidArgumentException;

/**
 * Why an expansion lists no achievement at all: they came to the game with Wrath of the Lich
 * King, and the unclassified group empties once each of them is dated.
 */
enum EmptyAchievementsReason: string
{
    case PredatesAchievements = 'predates_achievements';
    case AllDated = 'all_dated';

    public static function for(ExpansionId $expansionId, int $achievementCount): ?self
    {
        if ($achievementCount < 0) {
            throw new InvalidArgumentException(sprintf('An expansion cannot hold %d achievements.', $achievementCount));
        }

        return match (true) {
            $achievementCount > 0 => null,
            $expansionId->value === ExpansionId::UNCLASSIFIED => self::AllDated,
            $expansionId->value < ExpansionId::WRATH_OF_THE_LICH_KING => self::PredatesAchievements,
            default => null,
        };
    }
}
