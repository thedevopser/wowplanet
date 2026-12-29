<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use RuntimeException;

/**
 * A history without a client for one of its expansions would date the elements of that
 * expansion from the next one, without any error.
 */
final class IncompleteClientHistoryException extends RuntimeException
{
    public static function missing(string $family, int $major): self
    {
        return new self(sprintf('No %s client pinned for the major version %d.', $family, $major));
    }
}
