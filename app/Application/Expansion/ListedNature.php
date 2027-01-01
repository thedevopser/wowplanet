<?php

declare(strict_types=1);

namespace App\Application\Expansion;

/**
 * What the list of the report can show, as the address spells it.
 */
enum ListedNature: string
{
    case Moved = 'moved';

    case Invalid = 'invalid';

    case Unclassified = 'unclassified';

    /**
     * Recipes that reached the game with another expansion than the one of their tier. It is
     * no change: most of them stay where they are.
     */
    case OffTier = 'off_tier';
}
