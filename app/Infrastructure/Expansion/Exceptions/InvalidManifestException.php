<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion\Exceptions;

use RuntimeException;
use Throwable;

final class InvalidManifestException extends RuntimeException
{
    public static function because(string $reason, ?Throwable $throwable = null): self
    {
        return new self('Invalid evidence manifest: '.$reason, 0, $throwable);
    }
}
