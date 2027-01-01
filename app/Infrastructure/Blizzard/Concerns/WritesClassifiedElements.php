<?php

declare(strict_types=1);

namespace App\Infrastructure\Blizzard\Concerns;

use App\Application\Expansion\ImportedExpansion;
use App\Domain\ValueObjects\EvidenceSource;
use App\Infrastructure\Expansion\OriginColumns;
use App\Models\WowAchievement;
use App\Models\WowQuest;
use App\Models\WowRecipe;

/**
 * Writes the elements of an import without undoing their classification.
 *
 * @phpstan-type ImportedElement array{data: array<string, bool|int|string|null>, expansion: ImportedExpansion}
 */
trait WritesClassifiedElements
{
    /**
     * The expansion of a kept element leaves the updated columns instead of being written back as
     * it was read: a reclassification may have changed it in between. Its line still carries one,
     * because PostgreSQL checks that the column is filled before it looks for a conflict.
     *
     * @param  class-string<WowQuest|WowAchievement|WowRecipe>  $model
     * @param  list<ImportedElement>  $elements
     * @param  list<string>  $columns  Updated on every element
     */
    private function writeElements(string $model, array $elements, array $columns): void
    {
        $classified = array_values(array_filter($elements, static fn (array $element): bool => $element['expansion']->isClassified));
        $kept = array_values(array_filter($elements, static fn (array $element): bool => ! $element['expansion']->isClassified));

        $this->upsertElements($model, $kept, $columns);
        $this->upsertElements($model, $classified, [...$columns, 'expansion_id', ...array_keys(OriginColumns::TYPES)]);
        $this->reportClassified($classified);
    }

    /**
     * @param  class-string<WowQuest|WowAchievement|WowRecipe>  $model
     * @param  list<ImportedElement>  $elements
     * @param  list<string>  $updated
     */
    private function upsertElements(string $model, array $elements, array $updated): void
    {
        if ($elements === []) {
            return;
        }

        $rows = array_map(
            static fn (array $element): array => [...$element['data'], ...$element['expansion']->classification->columns()],
            $elements,
        );

        $model::query()->upsert($rows, uniqueBy: ['id'], update: $updated);
    }

    /**
     * @param  list<ImportedElement>  $classified
     */
    private function reportClassified(array $classified): void
    {
        if ($classified === []) {
            return;
        }

        $unproved = count(array_filter(
            $classified,
            static fn (array $element): bool => $element['expansion']->classification->verdict->source === EvidenceSource::None,
        ));

        $this->info(sprintf('  Expansions: %d dated by the evidence files, %d left unclassified.', count($classified) - $unproved, $unproved));
    }
}
