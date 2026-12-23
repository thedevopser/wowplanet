<?php

declare(strict_types=1);

namespace App\Application\Seo;

/**
 * The collections the database lists, each cut by the scopes its pages offer.
 */
enum ListingCollection: string
{
    case Mounts = 'mounts';
    case Pets = 'pets';
    case Decors = 'decors';
    case Appearances = 'appearances';
    case Achievements = 'achievements';
    case Quests = 'quests';
    case Recipes = 'recipes';

    /**
     * @return list<ListingScope>
     */
    public function scopes(): array
    {
        return match ($this) {
            self::Mounts, self::Pets, self::Decors => [ListingScope::Expansion, ListingScope::Category],
            self::Appearances => [ListingScope::Slot],
            self::Achievements, self::Quests => [ListingScope::Expansion],
            self::Recipes => [ListingScope::Profession],
        };
    }
}
