<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion\Exceptions;

use RuntimeException;

/**
 * An evidence file is missing or breaks its format. The path travels apart from the reason:
 * the page names the file, the log keeps both.
 */
final class UnreadableEvidenceException extends RuntimeException
{
    private function __construct(
        public readonly string $path,
        string $reason,
    ) {
        parent::__construct(sprintf('Unreadable evidence file %s: %s.', $path, $reason));
    }

    public static function missing(string $path): self
    {
        return new self($path, 'missing');
    }

    public static function empty(string $path): self
    {
        return new self($path, 'empty');
    }

    public static function header(string $path): self
    {
        return new self($path, 'unexpected header');
    }

    public static function truncated(string $path): self
    {
        return new self($path, 'no line break at the end');
    }

    public static function line(string $path, int $line): self
    {
        return new self($path, sprintf('invalid line %d', $line));
    }
}
