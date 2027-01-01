<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Domain\ValueObjects\ClassifiedType;
use App\Infrastructure\Expansion\OriginColumns;
use App\Models\ExpansionReclassification;
use App\Models\WowAchievement;
use App\Models\WowQuest;
use App\Models\WowRecipe;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * The tables a reclassification and its undo write: the quests, the achievements and the recipes.
 * The queries go around Eloquent, which would date the lines: `updated_at` belongs to the imports.
 *
 * @phpstan-type ElementState array{id: int, expansion_id: int, origin_source: string|null, origin_method: string|null, origin_version: string|null, origin_patch: int|null, origin_tier_id: int|null, origin_arrival: int|null}
 */
final readonly class ReclassifiedCatalogue
{
    /** @var array<string, string> */
    private const array TABLES = [
        ClassifiedType::Quest->value => 'wow_quests',
        ClassifiedType::Achievement->value => 'wow_achievements',
        ClassifiedType::Recipe->value => 'wow_recipes',
    ];

    /**
     * The columns written together, with their PostgreSQL type.
     *
     * @var array<string, string>
     */
    private const array WRITTEN = ['expansion_id' => 'smallint', ...OriginColumns::TYPES];

    private const string LOCK_TIMEOUT = '5s';

    private const string LOCK_NOT_AVAILABLE = '55P03';

    private const int ROWS_PER_WRITE = 5000;

    /**
     * The site keeps reading the locked tables, while any write waits for the transaction to end.
     */
    public function lock(): void
    {
        DB::statement(sprintf("SET LOCAL lock_timeout = '%s'", self::LOCK_TIMEOUT));

        try {
            DB::statement(sprintf('LOCK TABLE %s IN SHARE ROW EXCLUSIVE MODE', implode(', ', self::TABLES)));
        } catch (QueryException $queryException) {
            throw $queryException->getCode() === self::LOCK_NOT_AVAILABLE
                ? ReclassificationRefusedException::busy($queryException)
                : $queryException;
        }
    }

    /**
     * @return list<ClassifiedType>
     */
    public function types(): array
    {
        return array_map(ClassifiedType::from(...), array_keys(self::TABLES));
    }

    /**
     * @return array<string, int>
     */
    public function activeCounts(): array
    {
        return array_map(static fn (string $table): int => DB::table($table)->where('is_active', true)->count(), self::TABLES);
    }

    /**
     * @return iterable<int, ElementState>
     */
    public function activeStates(ClassifiedType $classifiedType): iterable
    {
        $query = match ($classifiedType) {
            ClassifiedType::Quest => WowQuest::query(),
            ClassifiedType::Achievement => WowAchievement::query(),
            ClassifiedType::Recipe => WowRecipe::query(),
            default => throw $this->notReclassified($classifiedType),
        };

        foreach ($query->select(['id', ...array_keys(self::WRITTEN)])->where('is_active', true)->cursor() as $element) {
            yield [
                'id' => $element->id,
                'expansion_id' => $element->expansion_id,
                'origin_source' => $element->origin_source,
                'origin_method' => $element->origin_method,
                'origin_version' => $element->origin_version,
                'origin_patch' => $element->origin_patch,
                'origin_tier_id' => $element->origin_tier_id,
                'origin_arrival' => $element->origin_arrival,
            ];
        }
    }

    /**
     * Only the last reclassification can be undone: the previous restore point goes away.
     */
    public function forgetRestorePoint(): void
    {
        DB::table('expansion_restore_points')->delete();
    }

    /**
     * Keeps the current state of each element, then writes the new one.
     *
     * @param  list<ElementState>  $states
     */
    public function write(ExpansionReclassification $expansionReclassification, ClassifiedType $classifiedType, array $states): void
    {
        foreach (array_chunk($states, self::ROWS_PER_WRITE) as $chunk) {
            $this->keep($expansionReclassification, $classifiedType, array_column($chunk, 'id'));
            $this->replace($this->tableOf($classifiedType), $chunk);
        }
    }

    /**
     * Gives the kept state back. An element created since keeps its own, even under the identifier
     * of a deleted one. Without a date of creation, no import has created it since.
     *
     * @return int The elements restored
     */
    public function restore(ExpansionReclassification $expansionReclassification): int
    {
        $elements = 0;

        foreach (self::TABLES as $type => $table) {
            $elements += DB::update(sprintf(
                'UPDATE %s AS element SET %s FROM expansion_restore_points AS kept
                WHERE kept.reclassification_id = ? AND kept.type = ? AND kept.element_id = element.id
                AND (element.created_at IS NULL OR element.created_at <= ?)',
                $table,
                $this->assignmentsFrom('kept'),
            ), [$expansionReclassification->id, $type, $expansionReclassification->created_at]);
        }

        return $elements;
    }

    private function assignmentsFrom(string $source): string
    {
        return implode(', ', array_map(static fn (string $column): string => sprintf('%1$s = %2$s.%1$s', $column, $source), array_keys(self::WRITTEN)));
    }

    private function tableOf(ClassifiedType $classifiedType): string
    {
        return self::TABLES[$classifiedType->value] ?? throw $this->notReclassified($classifiedType);
    }

    private function notReclassified(ClassifiedType $classifiedType): \InvalidArgumentException
    {
        return new \InvalidArgumentException('Not a reclassified type: '.$classifiedType->value);
    }

    /**
     * @param  list<int>  $identifiers
     */
    private function keep(ExpansionReclassification $expansionReclassification, ClassifiedType $classifiedType, array $identifiers): void
    {
        $columns = array_keys(self::WRITTEN);

        DB::table('expansion_restore_points')->insertUsing(
            ['reclassification_id', 'type', 'element_id', ...$columns],
            DB::table($this->tableOf($classifiedType))
                ->selectRaw('?::bigint, ?::text, id', [$expansionReclassification->id, $classifiedType->value])
                ->addSelect($columns)
                ->whereIntegerInRaw('id', $identifiers),
        );
    }

    /**
     * @param  list<ElementState>  $states
     */
    private function replace(string $table, array $states): void
    {
        $definitions = array_map(static fn (string $column, string $type): string => $column.' '.$type, array_keys(self::WRITTEN), self::WRITTEN);

        DB::update(sprintf(
            'UPDATE %s AS element SET %s FROM jsonb_to_recordset(?::jsonb) AS fresh(id integer, %s) WHERE element.id = fresh.id',
            $table,
            $this->assignmentsFrom('fresh'),
            implode(', ', $definitions),
        ), [json_encode($states, JSON_THROW_ON_ERROR)]);
    }
}
