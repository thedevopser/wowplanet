<?php

declare(strict_types=1);

namespace App\Domain\Services;

use App\Domain\ValueObjects\AttEvidence;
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
    /**
     * Blizzard wins over ATT, which only speaks where Blizzard dates nothing.
     */
    public function classify(?BlizzardEvidence $blizzardEvidence, ?AttEvidence $attEvidence): ExpansionVerdict
    {
        return $this->verdict(
            $this->arrival($blizzardEvidence, $attEvidence),
            $blizzardEvidence?->expansion instanceof ExpansionId ? EvidenceSource::Blizzard : EvidenceSource::Att,
            $this->disagree($blizzardEvidence, $attEvidence),
        );
    }

    /**
     * A recipe belongs to its profession tier, whenever it reached the game.
     */
    public function classifyRecipe(?RecipeTier $recipeTier, ?BlizzardEvidence $blizzardEvidence, ?AttEvidence $attEvidence): ExpansionVerdict
    {
        return $this->verdict($recipeTier?->expansion(), EvidenceSource::Tier, $this->disagree($blizzardEvidence, $attEvidence));
    }

    public function arrival(?BlizzardEvidence $blizzardEvidence, ?AttEvidence $attEvidence): ?ExpansionId
    {
        return $blizzardEvidence->expansion ?? $attEvidence?->expansion;
    }

    private function disagree(?BlizzardEvidence $blizzardEvidence, ?AttEvidence $attEvidence): bool
    {
        $blizzard = $blizzardEvidence?->expansion;
        $att = $attEvidence?->expansion;

        return $blizzard instanceof ExpansionId && $att instanceof ExpansionId && $blizzard->value !== $att->value;
    }

    private function verdict(?ExpansionId $expansionId, EvidenceSource $evidenceSource, bool $isDisagreement): ExpansionVerdict
    {
        return $expansionId instanceof ExpansionId
            ? new ExpansionVerdict($expansionId, $evidenceSource, $isDisagreement)
            : new ExpansionVerdict(new ExpansionId(ExpansionId::UNCLASSIFIED), EvidenceSource::None, $isDisagreement);
    }
}
