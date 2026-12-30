<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion;

use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\ClassifiedType;
use App\Domain\ValueObjects\RecipeTier;

/**
 * Everything the versioned files say of the catalogue.
 */
final readonly class CatalogueEvidence
{
    /**
     * @param  array<value-of<ClassifiedType>, array<int, BlizzardEvidence>>  $blizzard  By type, then by identifier
     * @param  array<int, RecipeTier>  $recipeTiers
     */
    public function __construct(
        public array $blizzard,
        public array $recipeTiers,
    ) {}

    public function blizzardOf(ClassifiedType $classifiedType, int $identifier): ?BlizzardEvidence
    {
        return $this->blizzard[$classifiedType->value][$identifier] ?? null;
    }
}
