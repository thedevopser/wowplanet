<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Domain\ValueObjects\ElementOrigin;
use App\Domain\ValueObjects\ExpansionVerdict;

/**
 * The expansion the rule gives an element, with the origin that justifies it.
 */
final readonly class Classification
{
    public function __construct(
        public ExpansionVerdict $verdict,
        public ElementOrigin $origin,
    ) {}
}
