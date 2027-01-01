<?php

declare(strict_types=1);

namespace App\Application\Expansion;

/**
 * What the rule says of an element an import reads, and whether the import applies it or keeps
 * the expansion already stored.
 */
final readonly class ImportedExpansion
{
    public function __construct(
        public Classification $classification,
        public bool $isClassified,
    ) {}
}
