<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Domain\ValueObjects\ExpansionId;

/**
 * What ATT says of an achievement the identifiers place in Draenor or in Legion.
 */
enum DraenorLegionAnswer
{
    case Same;

    case Other;

    /**
     * ATT gives a third expansion, or no date at all.
     */
    case Neither;

    public static function between(?int $att, ExpansionId $byIdentifier): self
    {
        if ($att === $byIdentifier->value) {
            return self::Same;
        }

        return in_array($att, [ExpansionId::WARLORDS_OF_DRAENOR, ExpansionId::LEGION], true) ? self::Other : self::Neither;
    }
}
