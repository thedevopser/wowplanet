<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Domain\ValueObjects\ClassifiedType;
use App\Models\WowAchievement;
use App\Models\WowAppearance;
use App\Models\WowMount;
use App\Models\WowPet;
use App\Models\WowQuest;
use App\Models\WowRecipe;
use Generator;

/**
 * Reads the active elements of the catalogue, the only ones the site shows, type by type.
 */
final readonly class ActiveCatalogue
{
    /**
     * @return Generator<int, CatalogueElement>
     */
    public function elements(): Generator
    {
        foreach (ClassifiedType::cases() as $type) {
            foreach ($this->rowsOf($type) as $row) {
                yield new CatalogueElement($type, $row->id, $row->name_fr, $this->expansionOf($row));
            }
        }
    }

    /**
     * @return iterable<int, WowQuest|WowAchievement|WowAppearance|WowMount|WowPet|WowRecipe>
     */
    private function rowsOf(ClassifiedType $classifiedType): iterable
    {
        $query = match ($classifiedType) {
            ClassifiedType::Quest => WowQuest::query()->select(['id', 'name_fr', 'expansion_id']),
            ClassifiedType::Achievement => WowAchievement::query()->select(['id', 'name_fr', 'expansion_id']),
            ClassifiedType::Appearance => WowAppearance::query()->select(['id', 'name_fr', 'expansion_id']),
            ClassifiedType::Mount => WowMount::query()->select(['id', 'name_fr']),
            ClassifiedType::Pet => WowPet::query()->select(['id', 'name_fr']),
            ClassifiedType::Recipe => WowRecipe::query()->select(['id', 'name_fr', 'expansion_id']),
        };

        return $query->where('is_active', true)->orderBy('id')->cursor();
    }

    private function expansionOf(WowQuest|WowAchievement|WowAppearance|WowMount|WowPet|WowRecipe $row): ?int
    {
        return $row instanceof WowMount || $row instanceof WowPet ? null : $row->expansion_id;
    }
}
