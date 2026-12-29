<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

/**
 * The identifiers a client holds, kept as keys for direct lookups.
 */
final readonly class ClientContents
{
    /**
     * @param  array<int, true>  $identifiers
     */
    public function __construct(
        public ClientVersion $version,
        public array $identifiers,
    ) {}

    public function holds(int $identifier): bool
    {
        return isset($this->identifiers[$identifier]);
    }
}
