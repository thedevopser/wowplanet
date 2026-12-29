<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

/**
 * The expansion proposed for an element, and the source that justifies it.
 */
final readonly class ExpansionVerdict
{
    public function __construct(
        public ExpansionId $expansion,
        public EvidenceSource $source,
    ) {}
}
