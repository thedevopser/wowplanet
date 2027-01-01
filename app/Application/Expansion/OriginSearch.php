<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Domain\ValueObjects\ClassifiedType;
use App\Infrastructure\Reference\ReferenceValue;
use App\Models\WowAchievement;
use App\Models\WowQuest;
use App\Models\WowRecipe;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Finds active quests, achievements and recipes by name or identifier, with the expansion the
 * site shows and the origin recorded for it.
 *
 * @phpstan-type RecordedOrigin array{source: string, method: string|null, version: string|null, patch: int|null, tierId: int|null, arrival: int|null}
 * @phpstan-type FoundElement array{type: string, id: int, nameFr: string, nameEn: string|null, profession: string|null, wowheadId: int|null, expansion: int, origin: RecordedOrigin|null}
 * @phpstan-type OriginPage array{items: list<FoundElement>, total: int, page: int, pageCount: int, perPage: int}
 */
final readonly class OriginSearch
{
    /**
     * The types whose origin is recorded, in the order of the results.
     *
     * @var list<ClassifiedType>
     */
    public const array TYPES = [ClassifiedType::Quest, ClassifiedType::Achievement, ClassifiedType::Recipe];

    private const int PER_PAGE = 50;

    /**
     * The signs of a pattern are escaped once the accents are gone, since `unaccent` turns the
     * full-width ones into plain ones. As a subquery, it is computed once and not for each line.
     */
    private const string PATTERN = <<<'SQL'
        (SELECT '%' || regexp_replace(unaccent(?), '([\\%_])', '\\\1', 'g') || '%')
        SQL;

    /**
     * A page past the last one gives the last one.
     *
     * @return OriginPage
     */
    public function read(OriginQuery $originQuery): array
    {
        if ($originQuery->search === '') {
            return $this->page([], 0, 1, 1);
        }

        $found = $this->found($originQuery);
        $total = $found->count();
        $pageCount = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($originQuery->page, $pageCount);

        return $this->page($this->items($this->ordered($found, $originQuery->search)->forPage($page, self::PER_PAGE)), $total, $page, $pageCount);
    }

    /**
     * @param  list<FoundElement>  $items
     * @return OriginPage
     */
    private function page(array $items, int $total, int $page, int $pageCount): array
    {
        return ['items' => $items, 'total' => $total, 'page' => $page, 'pageCount' => $pageCount, 'perPage' => self::PER_PAGE];
    }

    private function found(OriginQuery $originQuery): Builder
    {
        $queries = array_map(
            fn (ClassifiedType $classifiedType): Builder => $this->matching($classifiedType, $originQuery->search),
            $originQuery->types(),
        );
        $union = array_shift($queries) ?? throw new \LogicException('A search covers at least one type.');

        foreach ($queries as $query) {
            $union->unionAll($query);
        }

        return DB::query()->fromSub($union, 'found');
    }

    private function matching(ClassifiedType $classifiedType, string $search): Builder
    {
        $rank = array_search($classifiedType, self::TYPES, true);

        return DB::table($this->tableOf($classifiedType))
            ->selectRaw('?::text AS type, ?::integer AS type_rank, id, name_fr', [$classifiedType->value, $rank])
            ->where('is_active', true)
            ->where(function (Builder $builder) use ($search): void {
                $builder
                    ->whereRaw('unaccent(name_fr) ILIKE '.self::PATTERN, [$search])
                    ->orWhereRaw('unaccent(name_en) ILIKE '.self::PATTERN, [$search]);

                if (ctype_digit($search)) {
                    $builder->orWhereRaw('id = ?::numeric', [$search]);
                }
            });
    }

    private function ordered(Builder $builder, string $search): Builder
    {
        if (ctype_digit($search)) {
            $builder->orderByRaw('id = ?::numeric DESC', [$search]);
        }

        return $builder->orderBy('name_fr')->orderBy('type_rank')->orderBy('id');
    }

    private function tableOf(ClassifiedType $classifiedType): string
    {
        return match ($classifiedType) {
            ClassifiedType::Quest => 'wow_quests',
            ClassifiedType::Achievement => 'wow_achievements',
            ClassifiedType::Recipe => 'wow_recipes',
            default => throw $this->notRecorded($classifiedType),
        };
    }

    /**
     * @return list<FoundElement>
     */
    private function items(Builder $builder): array
    {
        $references = $this->references($builder);
        $elements = [];

        foreach (self::TYPES as $type) {
            $listed = array_filter($references, static fn (array $reference): bool => $reference['type'] === $type->value);
            $elements[$type->value] = $this->elements($type, array_column($listed, 'id'));
        }

        return array_values(array_filter(array_map(
            static fn (array $reference): ?array => $elements[$reference['type']][$reference['id']] ?? null,
            $references,
        )));
    }

    /**
     * @return list<array{type: string, id: int}>
     */
    private function references(Builder $builder): array
    {
        $references = [];

        foreach ($builder->get(['type', 'id']) as $row) {
            $references[] = ['type' => ReferenceValue::string($row->type), 'id' => ReferenceValue::int($row->id)];
        }

        return $references;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, FoundElement>
     */
    private function elements(ClassifiedType $classifiedType, array $ids): array
    {
        $elements = match ($classifiedType) {
            ClassifiedType::Quest => WowQuest::query()->whereIn('id', $ids)->get(),
            ClassifiedType::Achievement => WowAchievement::query()->whereIn('id', $ids)->get(),
            ClassifiedType::Recipe => WowRecipe::query()->with('profession')->whereIn('id', $ids)->get(),
            default => throw $this->notRecorded($classifiedType),
        };
        $items = [];

        foreach ($elements as $element) {
            $items[$element->id] = $this->item($classifiedType->value, $element);
        }

        return $items;
    }

    private function notRecorded(ClassifiedType $classifiedType): \InvalidArgumentException
    {
        return new \InvalidArgumentException('No origin is recorded for this type: '.$classifiedType->value);
    }

    /**
     * @return FoundElement
     */
    private function item(string $type, WowQuest|WowAchievement|WowRecipe $element): array
    {
        return [
            'type' => $type,
            'id' => $element->id,
            'nameFr' => $element->name_fr,
            'nameEn' => $element->name_en,
            'profession' => $element instanceof WowRecipe ? $element->profession?->name_fr : null,
            'wowheadId' => $element instanceof WowRecipe ? $this->wowheadSpell($element) : $element->id,
            'expansion' => $element->expansion_id,
            'origin' => $this->origin($element),
        ];
    }

    private function wowheadSpell(WowRecipe $wowRecipe): ?int
    {
        return $wowRecipe->wowhead_spell_id > 0 ? $wowRecipe->wowhead_spell_id : null;
    }

    /**
     * @return RecordedOrigin|null
     */
    private function origin(WowQuest|WowAchievement|WowRecipe $element): ?array
    {
        if ($element->origin_source === null) {
            return null;
        }

        return [
            'source' => $element->origin_source,
            'method' => $element->origin_method,
            'version' => $element->origin_version,
            'patch' => $element->origin_patch,
            'tierId' => $element->origin_tier_id,
            'arrival' => $element->origin_arrival,
        ];
    }
}
