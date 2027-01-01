<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

/**
 * How Blizzard's own files date an element, as spelled in the versioned evidence.
 */
enum EvidenceMethod: string
{
    case Client = 'client';

    case Spell = 'spell';

    case Item = 'item';

    case ItemExpansion = 'item_expansion';

    case Category = 'category';

    /**
     * The category of an achievement names no expansion at all.
     */
    case SilentCategory = 'silent_category';

    case Undecided = 'undecided';

    /**
     * Whether the date is the one of a client that holds the element, its spell or its item.
     */
    public function isPresence(): bool
    {
        return match ($this) {
            self::Client, self::Spell, self::Item => true,
            self::ItemExpansion, self::Category, self::SilentCategory, self::Undecided => false,
        };
    }

    /**
     * Whether the date is written in the client rather than read from what it holds.
     */
    public function isDeclaration(): bool
    {
        return match ($this) {
            self::ItemExpansion, self::Category => true,
            self::Client, self::Spell, self::Item, self::SilentCategory, self::Undecided => false,
        };
    }
}
