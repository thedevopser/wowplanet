<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\ExpansionChange;
use App\Domain\ValueObjects\ExpansionVerdict;
use App\Models\WowQuest;

/**
 * An active quest with its evidence, the expansion proposed for it and what that would change.
 */
final readonly class ClassifiedQuest
{
    public ExpansionChange $change;

    public function __construct(
        public WowQuest $quest,
        public ?BlizzardEvidence $evidence,
        public ExpansionVerdict $verdict,
    ) {
        $this->change = ExpansionChange::between($quest->expansion_id, $verdict->expansion);
    }

    public function countKey(): string
    {
        return $this->quest->expansion_id.':'.$this->verdict->expansion->value.':'.$this->verdict->source->value;
    }

    /**
     * Whether the report keeps a line for this quest: the others are only counted.
     */
    public function isListed(): bool
    {
        return match ($this->change) {
            ExpansionChange::Moved, ExpansionChange::Invalid, ExpansionChange::Unclassified => true,
            ExpansionChange::FirstDated, ExpansionChange::Unchanged => false,
        };
    }
}
