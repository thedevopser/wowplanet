<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Domain\Services\ExpansionClassifier;
use App\Domain\ValueObjects\AttEvidence;
use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\ClassifiedType;
use App\Domain\ValueObjects\ElementOrigin;
use App\Domain\ValueObjects\EvidenceSource;
use App\Infrastructure\Expansion\CatalogueEvidence;

/**
 * The only door to the classification rule: it picks the rule of each type and keeps, with the
 * expansion, the evidence that gave it. A report, a reclassification and an import cannot disagree.
 */
final readonly class ElementClassifier
{
    private const string MISSING_EVIDENCE = 'The rule named a source that has no evidence.';

    public function __construct(private ExpansionClassifier $expansionClassifier) {}

    public function classify(ClassifiedType $classifiedType, int $identifier, CatalogueEvidence $catalogueEvidence): Classification
    {
        $blizzard = $catalogueEvidence->blizzardOf($classifiedType, $identifier);
        $att = $catalogueEvidence->attOf($classifiedType, $identifier);

        return match ($classifiedType) {
            ClassifiedType::Achievement => $this->achievement($identifier, $blizzard, $att),
            ClassifiedType::Recipe => $this->recipe($identifier, $catalogueEvidence, $blizzard, $att),
            default => $this->arrival($blizzard, $att),
        };
    }

    private function achievement(int $identifier, ?BlizzardEvidence $blizzardEvidence, ?AttEvidence $attEvidence): Classification
    {
        $verdict = $this->expansionClassifier->classifyAchievement($identifier, $blizzardEvidence, $attEvidence);

        return new Classification($verdict, $this->origin($verdict->source, $blizzardEvidence, $attEvidence));
    }

    /**
     * The origin of its arrival is kept even when the tier places the recipe nowhere.
     */
    private function recipe(int $identifier, CatalogueEvidence $catalogueEvidence, ?BlizzardEvidence $blizzardEvidence, ?AttEvidence $attEvidence): Classification
    {
        $tier = $catalogueEvidence->recipeTiers[$identifier] ?? null;
        $verdict = $this->expansionClassifier->classifyRecipe($tier, $blizzardEvidence, $attEvidence);
        $arrival = $this->expansionClassifier->arrival($blizzardEvidence, $attEvidence);

        return new Classification(
            $verdict,
            $this->arrival($blizzardEvidence, $attEvidence)->origin->ofRecipe($verdict->source, $tier, $arrival),
        );
    }

    private function arrival(?BlizzardEvidence $blizzardEvidence, ?AttEvidence $attEvidence): Classification
    {
        $verdict = $this->expansionClassifier->classify($blizzardEvidence, $attEvidence);

        return new Classification($verdict, $this->origin($verdict->source, $blizzardEvidence, $attEvidence));
    }

    private function origin(EvidenceSource $evidenceSource, ?BlizzardEvidence $blizzardEvidence, ?AttEvidence $attEvidence): ElementOrigin
    {
        return match ($evidenceSource) {
            EvidenceSource::None => ElementOrigin::unproved(),
            EvidenceSource::Att => ElementOrigin::att($attEvidence ?? throw new \LogicException(self::MISSING_EVIDENCE)),
            default => ElementOrigin::client($evidenceSource, $blizzardEvidence ?? throw new \LogicException(self::MISSING_EVIDENCE)),
        };
    }
}
