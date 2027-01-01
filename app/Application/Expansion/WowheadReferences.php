<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Domain\ValueObjects\ClassifiedType;
use App\Models\ExpansionReportItem;
use App\Models\WowAppearance;
use App\Models\WowMount;
use App\Models\WowPet;
use App\Models\WowRecipe;
use Illuminate\Database\Eloquent\Builder;

/**
 * The identifiers Wowhead files the listed elements under, read from the catalogue of the day.
 * An element without one is left out.
 */
final readonly class WowheadReferences
{
    /**
     * @param  list<ExpansionReportItem>  $items
     * @return array<value-of<ClassifiedType>, array<int, int>>
     */
    public function of(array $items): array
    {
        $identifiers = [];

        foreach ($items as $item) {
            $identifiers[$item->type->value][] = $item->element_id;
        }

        $references = [];

        foreach ($identifiers as $type => $ids) {
            $references[$type] = $this->ofType(ClassifiedType::from($type), $ids);
        }

        return $references;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    private function ofType(ClassifiedType $classifiedType, array $ids): array
    {
        return match ($classifiedType) {
            ClassifiedType::Quest, ClassifiedType::Achievement => array_combine($ids, $ids),
            ClassifiedType::Appearance => $this->column(WowAppearance::query(), 'item_id', $ids),
            ClassifiedType::Mount => $this->column(WowMount::query(), 'source_spell_id', $ids),
            ClassifiedType::Pet => $this->column(WowPet::query(), 'creature_id', $ids),
            ClassifiedType::Recipe => $this->column(WowRecipe::query(), 'wowhead_spell_id', $ids),
        };
    }

    /**
     * @param  Builder<WowAppearance>|Builder<WowMount>|Builder<WowPet>|Builder<WowRecipe>  $builder
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    private function column(Builder $builder, string $column, array $ids): array
    {
        $references = [];

        foreach ($builder->whereIn('id', $ids)->where($column, '>', 0)->pluck($column, 'id') as $id => $reference) {
            if (is_int($id) && is_int($reference)) {
                $references[$id] = $reference;
            }
        }

        return $references;
    }
}
