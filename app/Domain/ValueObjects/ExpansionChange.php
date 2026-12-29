<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

/**
 * What a reclassification would do to an element.
 */
enum ExpansionChange: string
{
    case Invalid = 'invalid';

    case Unclassified = 'unclassified';

    case FirstDated = 'first_dated';

    case Moved = 'moved';

    case Unchanged = 'unchanged';

    /**
     * The order of the arms matters: an invalid expansion is reported as such even when
     * nothing dates the element.
     */
    public static function between(?int $current, ExpansionId $proposed): self
    {
        return match (true) {
            $current !== null && ! ExpansionId::exists($current) => self::Invalid,
            $proposed->value === ExpansionId::UNCLASSIFIED => self::Unclassified,
            $current === null, $current === ExpansionId::UNCLASSIFIED => self::FirstDated,
            $current !== $proposed->value => self::Moved,
            default => self::Unchanged,
        };
    }
}
