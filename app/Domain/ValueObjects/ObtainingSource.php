<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

/**
 * The ways a collectible is obtained, as a listing introduction names them. The order of the
 * cases breaks a tie between two ways that bring as many items.
 */
enum ObtainingSource: string
{
    case Vendor = 'vendor';
    case Achievement = 'achievement';
    case Quest = 'quest';
    case Reputation = 'reputation';
    case RaidDrop = 'raid_drop';
    case DungeonDrop = 'dungeon_drop';
    case RareCreature = 'rare_creature';
    case Treasure = 'treasure';
    case WorldDrop = 'world_drop';
    case Profession = 'profession';
    case Pvp = 'pvp';
    case Store = 'store';
    case TradingPost = 'trading_post';
    case WorldEvent = 'world_event';
    case PetBattle = 'pet_battle';
    case Timewalking = 'timewalking';
    case Delve = 'delve';
    case Promotion = 'promotion';
}
