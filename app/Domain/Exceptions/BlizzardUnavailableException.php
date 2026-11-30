<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use RuntimeException;

class BlizzardUnavailableException extends RuntimeException
{
    public const int DEFAULT_RETRY_AFTER_SECONDS = 30;

    private function __construct(private readonly int $retryAfterSeconds)
    {
        parent::__construct(sprintf('Blizzard API is saturated, retry in %d seconds.', $retryAfterSeconds));
    }

    public static function retryAfter(int $seconds): self
    {
        return new self($seconds > 0 ? $seconds : self::DEFAULT_RETRY_AFTER_SECONDS);
    }

    /**
     * Only a delay in seconds is read: an HTTP date falls back to the default delay.
     */
    public static function fromRetryAfterHeader(string $header): self
    {
        return self::retryAfter(ctype_digit($header) ? (int) $header : self::DEFAULT_RETRY_AFTER_SECONDS);
    }

    public function retryAfterSeconds(): int
    {
        return $this->retryAfterSeconds;
    }
}
