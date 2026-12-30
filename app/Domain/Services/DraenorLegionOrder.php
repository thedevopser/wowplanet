<?php

declare(strict_types=1);

namespace App\Domain\Services;

use App\Domain\ValueObjects\ExpansionId;

/**
 * Tells Draenor from Legion by the order of the identifiers, for the achievements that no client
 * settles. It is only a comparison: no expansion is proposed from it.
 */
final class DraenorLegionOrder
{
    // @pest-mutate-ignore
    private const int FIRST_OF_LEGION = 10398;

    public static function expansionOf(int $achievement): ExpansionId
    {
        return new ExpansionId($achievement < self::FIRST_OF_LEGION ? ExpansionId::WARLORDS_OF_DRAENOR : ExpansionId::LEGION);
    }
}
