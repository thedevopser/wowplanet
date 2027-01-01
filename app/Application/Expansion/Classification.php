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

    /**
     * The expansion and its origin, as one write puts them on the line of the element.
     *
     * @return array{expansion_id: int, origin_source: string, origin_method: string|null, origin_version: string|null, origin_patch: int|null, origin_tier_id: int|null, origin_arrival: int|null}
     */
    public function columns(): array
    {
        return ['expansion_id' => $this->verdict->expansion->value, ...$this->origin->columns()];
    }
}
