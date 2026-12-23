<?php

declare(strict_types=1);

namespace App\Domain\Services;

use App\Domain\ValueObjects\ObtainingSource;
use InvalidArgumentException;

/**
 * Files the sources of the curated taxonomy, written in English and in some three hundred
 * variants, under the few ways of obtaining a listing introduction can name. A source that
 * names a place, a game mode or nothing at all (Undiscovered Sources) is filed nowhere: an
 * introduction leaves it out rather than guess.
 */
final class ObtainingSources
{
    // @pest-mutate-ignore
    public const int MAIN_SOURCES_LIMIT = 3;

    // @pest-mutate-ignore
    private const array EXACT = [
        'Vendor' => ObtainingSource::Vendor,
        'Achievement' => ObtainingSource::Achievement,
        'Class Hall Achievements' => ObtainingSource::Achievement,
        'Quest' => ObtainingSource::Quest,
        'Campaign' => ObtainingSource::Quest,
        'Reputation' => ObtainingSource::Reputation,
        'Reputations' => ObtainingSource::Reputation,
        'Renown' => ObtainingSource::Reputation,
        'Raid Drop' => ObtainingSource::RaidDrop,
        'Dungeon Drop' => ObtainingSource::DungeonDrop,
        'Rare Spawn' => ObtainingSource::RareCreature,
        'Rare' => ObtainingSource::RareCreature,
        'Rare Drop' => ObtainingSource::RareCreature,
        'World Boss' => ObtainingSource::RareCreature,
        'Treasure' => ObtainingSource::Treasure,
        'World Drop' => ObtainingSource::WorldDrop,
        'Zone Drop' => ObtainingSource::WorldDrop,
        'Drop' => ObtainingSource::WorldDrop,
        'Alchemy' => ObtainingSource::Profession,
        'Archaeology' => ObtainingSource::Profession,
        'Blacksmith' => ObtainingSource::Profession,
        'Blacksmithing' => ObtainingSource::Profession,
        'Cooking' => ObtainingSource::Profession,
        'Enchanting' => ObtainingSource::Profession,
        'Engineering' => ObtainingSource::Profession,
        'Fishing' => ObtainingSource::Profession,
        'Inscription' => ObtainingSource::Profession,
        'Jewelcrafting' => ObtainingSource::Profession,
        'Leatherworking' => ObtainingSource::Profession,
        'Tailoring' => ObtainingSource::Profession,
        'Vicious Saddle' => ObtainingSource::Pvp,
        'Gladiator' => ObtainingSource::Pvp,
        'Honor' => ObtainingSource::Pvp,
        'Mark of Honor' => ObtainingSource::Pvp,
        'Blizzard Store' => ObtainingSource::Store,
        'Blizzard Gear Store' => ObtainingSource::Store,
        'Darkmoon Faire' => ObtainingSource::WorldEvent,
        "Children's Week" => ObtainingSource::WorldEvent,
        'Feast of Winter Veil' => ObtainingSource::WorldEvent,
        'Brewfest' => ObtainingSource::WorldEvent,
        'Love is in the Air' => ObtainingSource::WorldEvent,
        "Hallow's End" => ObtainingSource::WorldEvent,
        'Noblegarden' => ObtainingSource::WorldEvent,
        'Midsummer Fire Festival' => ObtainingSource::WorldEvent,
        'Anniversary' => ObtainingSource::WorldEvent,
        '20th Anniversary' => ObtainingSource::WorldEvent,
        'Events' => ObtainingSource::WorldEvent,
        'World Events' => ObtainingSource::WorldEvent,
        'Pet Battle' => ObtainingSource::PetBattle,
        'Pet Charm' => ObtainingSource::PetBattle,
        'Raiding With Leashes' => ObtainingSource::PetBattle,
        'Celestial Tournament' => ObtainingSource::PetBattle,
        'Timewalking' => ObtainingSource::Timewalking,
        'Delves' => ObtainingSource::Delve,
        'Promotion' => ObtainingSource::Promotion,
        "Collector's Edition" => ObtainingSource::Promotion,
        'Annual Subscription' => ObtainingSource::Promotion,
        'Expansion Editions' => ObtainingSource::Promotion,
        'Recruit-A-Friend' => ObtainingSource::Promotion,
        'Twitch Drops' => ObtainingSource::Promotion,
        'Blizzcon' => ObtainingSource::Promotion,
    ];

    // @pest-mutate-ignore
    private const array PREFIXES = [
        'Renown: ' => ObtainingSource::Reputation,
        'World Drop: ' => ObtainingSource::WorldDrop,
        'Trading Post' => ObtainingSource::TradingPost,
    ];

    // @pest-mutate-ignore
    private const array SUFFIXES = [
        ' Vendor' => ObtainingSource::Vendor,
        ' Vendors' => ObtainingSource::Vendor,
        ' Reputation' => ObtainingSource::Reputation,
        ' Renown' => ObtainingSource::Reputation,
        ' Quest' => ObtainingSource::Quest,
        ' Rare Spawn' => ObtainingSource::RareCreature,
    ];

    /**
     * @param  array<string, int>  $itemCountsBySource
     * @return list<ObtainingSource>
     */
    public static function main(array $itemCountsBySource): array
    {
        $itemCounts = array_fill_keys(array_column(ObtainingSource::cases(), 'value'), 0);

        foreach ($itemCountsBySource as $source => $itemCount) {
            if ($itemCount < 0) {
                throw new InvalidArgumentException(sprintf('Source "%s" cannot bring %d items.', $source, $itemCount));
            }

            $obtainingSource = self::fileUnder((string) $source);

            if ($obtainingSource instanceof ObtainingSource) {
                $itemCounts[$obtainingSource->value] += $itemCount;
            }
        }

        // arsort keeps the declaration order between equal counts: the tie is broken by the enum.
        arsort($itemCounts);
        $broughtItems = array_filter($itemCounts, static fn (int $itemCount): bool => $itemCount > 0);

        return array_map(
            ObtainingSource::from(...),
            array_slice(array_keys($broughtItems), 0, self::MAIN_SOURCES_LIMIT),
        );
    }

    private static function fileUnder(string $source): ?ObtainingSource
    {
        if (array_key_exists($source, self::EXACT)) {
            return self::EXACT[$source];
        }

        foreach (self::PREFIXES as $prefix => $obtainingSource) {
            if (str_starts_with($source, $prefix)) {
                return $obtainingSource;
            }
        }

        foreach (self::SUFFIXES as $suffix => $obtainingSource) {
            if (str_ends_with($source, $suffix)) {
                return $obtainingSource;
            }
        }

        return null;
    }
}
