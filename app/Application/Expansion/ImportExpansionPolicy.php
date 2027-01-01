<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Domain\ValueObjects\ClassifiedType;
use App\Domain\ValueObjects\EvidenceSource;
use App\Infrastructure\Expansion\CatalogueEvidence;
use App\Models\WowAchievement;
use App\Models\WowQuest;
use App\Models\WowRecipe;

/**
 * Which elements an import classifies: what is new, what comes back, and what had no evidence
 * until now. Any other active element keeps the expansion a reclassification, its undoing or the
 * former ranking gave it.
 */
final readonly class ImportExpansionPolicy
{
    public function __construct(private ElementClassifier $elementClassifier) {}

    public function decide(
        ClassifiedType $classifiedType,
        int $identifier,
        WowQuest|WowAchievement|WowRecipe|null $stored,
        CatalogueEvidence $catalogueEvidence,
    ): ImportedExpansion {
        $classification = $this->elementClassifier->classify($classifiedType, $identifier, $catalogueEvidence);

        return new ImportedExpansion($classification, $this->isClassified($classification, $stored));
    }

    private function isClassified(Classification $classification, WowQuest|WowAchievement|WowRecipe|null $stored): bool
    {
        if ($stored === null || ! $stored->is_active) {
            return true;
        }

        return $stored->origin_source === EvidenceSource::None->value
            && $classification->verdict->source !== EvidenceSource::None;
    }
}
