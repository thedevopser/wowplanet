<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

/**
 * The expansion proposed for an element, the source that justifies it, and whether the sources
 * give its arrival in the game two different expansions.
 */
final readonly class ExpansionVerdict
{
    public function __construct(
        public ExpansionId $expansion,
        public EvidenceSource $source,
        public bool $isDisagreement,
    ) {}
}
