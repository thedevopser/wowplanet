<?php

declare(strict_types=1);

namespace App\Domain\Services;

use App\Domain\Exceptions\UnknownCatalogCategoryException;
use App\Domain\ValueObjects\CatalogCollection;

/**
 * Translation key of the label of each category the catalogue imports. The curated taxonomy
 * writes its categories in English, some of them as internal markers (TODO) and the wardrobe
 * slots as Blizzard codes (TWOHWEAPON): none of them may reach a title or a heading as is.
 */
final class CatalogCategoryLabels
{
    private const string CATEGORY_KEY_PREFIX = 'seo.database.categories.';

    private const string SLOT_KEY_PREFIX = 'database.slots.';

    // @pest-mutate-ignore
    private const array EXPANSIONS = [
        'Classic' => 'classic',
        'The Burning Crusade' => 'the_burning_crusade',
        'Burning Crusade' => 'the_burning_crusade',
        'Wrath of the Lich King' => 'wrath_of_the_lich_king',
        'Cataclysm' => 'cataclysm',
        'Mists of Pandaria' => 'mists_of_pandaria',
        'Warlords of Draenor' => 'warlords_of_draenor',
        'Legion' => 'legion',
        'Battle for Azeroth' => 'battle_for_azeroth',
        'Shadowlands' => 'shadowlands',
        'Dragonflight' => 'dragonflight',
        'The War Within' => 'the_war_within',
        'Midnight' => 'midnight',
    ];

    // @pest-mutate-ignore
    private const array MOUNTS = [
        'Mounts' => 'miscellaneous',
        'Limited Time' => 'limited_time',
        'Past Limited Time' => 'past_limited_time',
        'Racial' => 'racial',
        'Professions' => 'professions',
        'PVP' => 'pvp',
        'World Events' => 'world_events',
        'Promotion' => 'promotion',
        'Other' => 'other',
        'Mythic+' => 'mythic_plus',
    ];

    // @pest-mutate-ignore
    private const array PETS = [
        'Pets' => 'miscellaneous',
        'Promotion' => 'promotion',
        'Promotional' => 'promotion',
        'World Events' => 'world_events',
        'World Event' => 'world_events',
        'PVP' => 'pvp',
        'Profession' => 'professions',
        'Past Limited Time' => 'past_limited_time',
        'Raiding With Leashes' => 'raiding_with_leashes',
        'Pet Battle Dungeon' => 'pet_battle_dungeon',
        'Other' => 'other',
        'TODO' => 'unsorted',
    ];

    // @pest-mutate-ignore
    private const array DECORS = [
        'General' => 'general',
        'Limited Time' => 'limited_time',
        'Neighbourhoods' => 'neighbourhoods',
        'Profession' => 'professions',
        'Undiscovered' => 'undiscovered',
        'Promotion' => 'promotion',
        'PVP' => 'pvp',
        'World Events' => 'world_events',
    ];

    // @pest-mutate-ignore
    private const array SLOTS = [
        'CHEST', 'CLOAK', 'FEET', 'HAND', 'HEAD', 'HOLDABLE', 'LEGS', 'RANGED', 'SHIELD',
        'SHIRT', 'SHOULDER', 'TABARD', 'TWOHWEAPON', 'WAIST', 'WEAPON', 'WEAPONOFFHAND', 'WRIST',
    ];

    /**
     * @throws UnknownCatalogCategoryException
     */
    public function keyFor(CatalogCollection $catalogCollection, string $category): string
    {
        if ($catalogCollection === CatalogCollection::Appearances) {
            return $this->slotKey($category);
        }

        $labels = match ($catalogCollection) {
            CatalogCollection::Mounts => self::MOUNTS,
            CatalogCollection::Pets => self::PETS,
            CatalogCollection::Decors => self::DECORS,
        } + self::EXPANSIONS;

        if (! array_key_exists($category, $labels)) {
            throw UnknownCatalogCategoryException::in($catalogCollection, $category);
        }

        return self::CATEGORY_KEY_PREFIX.$labels[$category];
    }

    public function isExpansion(string $category): bool
    {
        return array_key_exists($category, self::EXPANSIONS);
    }

    private function slotKey(string $slot): string
    {
        if (! in_array($slot, self::SLOTS, true)) {
            throw UnknownCatalogCategoryException::in(CatalogCollection::Appearances, $slot);
        }

        return self::SLOT_KEY_PREFIX.$slot;
    }
}
