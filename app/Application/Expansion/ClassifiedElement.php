<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Domain\ValueObjects\AttEvidence;
use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\ClassifiedType;
use App\Domain\ValueObjects\EvidenceSource;
use App\Domain\ValueObjects\ExpansionChange;
use App\Domain\ValueObjects\ExpansionId;
use App\Domain\ValueObjects\ExpansionVerdict;
use App\Domain\ValueObjects\RecipeTier;

/**
 * An active element with its evidence, the expansion proposed for it and what that would
 * change. For a recipe, the tier decides and the evidence only tells its arrival in the game.
 */
final readonly class ClassifiedElement
{
    public ExpansionChange $change;

    public function __construct(
        public CatalogueElement $element,
        public ?BlizzardEvidence $blizzardEvidence,
        public ?AttEvidence $attEvidence,
        public ?RecipeTier $tier,
        public ExpansionVerdict $verdict,
        private ?ExpansionId $arrival,
    ) {
        $this->change = ExpansionChange::between($element->expansion, $verdict->expansion);
    }

    public function key(): string
    {
        return $this->element->type->value.':'.$this->element->id;
    }

    public function countKey(): string
    {
        return implode(':', [
            $this->element->type->value,
            $this->element->expansion,
            $this->verdict->expansion->value,
            $this->verdict->source->value,
        ]);
    }

    /**
     * Whether the report keeps a line for this element: the others are only counted.
     */
    public function isListed(): bool
    {
        return match ($this->change) {
            ExpansionChange::Moved, ExpansionChange::Invalid, ExpansionChange::Unclassified => true,
            ExpansionChange::FirstDated, ExpansionChange::Unchanged => $this->verdict->isDisagreement || $this->arrivedOffTier() || $this->isBetweenDraenorAndLegion(),
        };
    }

    private function arrivedOffTier(): bool
    {
        return $this->verdict->source === EvidenceSource::Tier
            && $this->arrival instanceof ExpansionId
            && $this->arrival->value !== $this->verdict->expansion->value;
    }

    /**
     * The achievements the maintainer reviews: no client settles them, and the site leaves them
     * unclassified today.
     */
    private function isBetweenDraenorAndLegion(): bool
    {
        return $this->element->type === ClassifiedType::Achievement
            && $this->element->expansion === ExpansionId::UNCLASSIFIED
            && $this->blizzardEvidence instanceof BlizzardEvidence
            && ! $this->blizzardEvidence->expansion instanceof ExpansionId;
    }
}
