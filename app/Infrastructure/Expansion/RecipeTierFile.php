<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion;

use App\Domain\ValueObjects\RecipeTier;
use InvalidArgumentException;

/**
 * The format of `blizzard/recipe_tier.csv`. An expansion that does not exist is read as it
 * stands: the report shows the recipe, the file is not at fault.
 */
final readonly class RecipeTierFile
{
    private const string HEADER = 'id,tier_id,expansion';

    /**
     * @param  array<int, RecipeTier>  $tiers
     */
    public function render(array $tiers): string
    {
        return new EvidenceLines(self::HEADER)->render(array_map($this->fields(...), $tiers));
    }

    /**
     * @return array<int, RecipeTier>
     */
    public function parse(string $contents, string $path): array
    {
        return new EvidenceLines(self::HEADER)->parse($contents, $path, $this->parseFields(...));
    }

    private function parseFields(string $fields): ?RecipeTier
    {
        if (preg_match('/^(\d+),(-?\d+)?$/D', $fields, $matches) !== 1) {
            return null;
        }

        try {
            $recipeTier = new RecipeTier((int) $matches[1], isset($matches[2]) ? (int) $matches[2] : null);
        } catch (InvalidArgumentException) {
            return null;
        }

        return $this->fields($recipeTier) === $fields ? $recipeTier : null;
    }

    private function fields(RecipeTier $recipeTier): string
    {
        return $recipeTier->id.','.$recipeTier->declaredExpansion;
    }
}
