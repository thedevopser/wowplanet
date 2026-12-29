<?php

declare(strict_types=1);

namespace App\Domain\Services;

use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\EvidenceSource;
use App\Domain\ValueObjects\ExpansionId;
use App\Domain\ValueObjects\ExpansionVerdict;

/**
 * The only rule that turns evidence into an expansion: the report and any write of an
 * expansion both go through it, so that a reclassification applies what the report showed.
 */
final readonly class ExpansionClassifier
{
    public function classify(?BlizzardEvidence $blizzardEvidence): ExpansionVerdict
    {
        $expansion = $blizzardEvidence?->expansion;

        return $expansion instanceof ExpansionId
            ? new ExpansionVerdict($expansion, EvidenceSource::Blizzard)
            : new ExpansionVerdict(new ExpansionId(ExpansionId::UNCLASSIFIED), EvidenceSource::None);
    }
}
