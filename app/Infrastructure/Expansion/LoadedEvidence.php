<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion;

/**
 * The evidence as read from the versioned files, with the fingerprint of what was read.
 */
final readonly class LoadedEvidence
{
    public function __construct(
        public CatalogueEvidence $evidence,
        public string $fingerprint,
    ) {}
}
