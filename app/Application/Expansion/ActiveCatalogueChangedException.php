<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use RuntimeException;

/**
 * A reclassification and its undo move elements between expansions: they can neither add nor lose one.
 */
final class ActiveCatalogueChangedException extends RuntimeException
{
    /**
     * @param  array<string, int>  $before
     * @param  array<string, int>  $after
     */
    public static function between(array $before, array $after): self
    {
        return new self(sprintf('The active elements changed from %s to %s.', json_encode($before), json_encode($after)));
    }
}
