<?php

declare(strict_types=1);

namespace App\Domain\Services;

use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\EvidenceSource;
use App\Domain\ValueObjects\ExpansionId;
use App\Domain\ValueObjects\ExpansionVerdict;
use App\Domain\ValueObjects\RecipeTier;

/**
 * The only rule that turns evidence into an expansion: the report and any write of an
 * expansion both go through it, so that a reclassification applies what the report showed.
 */
final readonly class ExpansionClassifier
{
    public function classify(?BlizzardEvidence $blizzardEvidence): ExpansionVerdict
    {
        return $this->verdict($blizzardEvidence?->expansion, EvidenceSource::Blizzard);
    }

    /**
     * A recipe belongs to its profession tier, whenever it reached the game.
     */
    public function classifyRecipe(?RecipeTier $recipeTier): ExpansionVerdict
    {
        return $this->verdict($recipeTier?->expansion(), EvidenceSource::Tier);
    }

    private function verdict(?ExpansionId $expansionId, EvidenceSource $evidenceSource): ExpansionVerdict
    {
        return $expansionId instanceof ExpansionId
            ? new ExpansionVerdict($expansionId, $evidenceSource)
            : new ExpansionVerdict(new ExpansionId(ExpansionId::UNCLASSIFIED), EvidenceSource::None);
    }
}
