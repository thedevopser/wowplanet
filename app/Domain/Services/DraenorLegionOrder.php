<?php

declare(strict_types=1);

namespace App\Domain\Services;

use App\Domain\ValueObjects\ExpansionId;

/**
 * Tells Draenor from Legion by the order of the identifiers, for the achievements that no client
 * settles. ExpansionClassifier says when it decides.
 */
final class DraenorLegionOrder
{
    /**
     * The last client of Pandaria ends at 8795.
     */
    // @pest-mutate-ignore
    public const int FIRST_OF_DRAENOR = 8796;

    // @pest-mutate-ignore
    private const int FIRST_OF_LEGION = 10398;

    public static function precedesDraenor(int $achievement): bool
    {
        return $achievement < self::FIRST_OF_DRAENOR;
    }

    public static function expansionOf(int $achievement): ExpansionId
    {
        return new ExpansionId($achievement < self::FIRST_OF_LEGION ? ExpansionId::WARLORDS_OF_DRAENOR : ExpansionId::LEGION);
    }
}
