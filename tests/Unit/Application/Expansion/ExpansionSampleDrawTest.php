<?php

declare(strict_types=1);

use App\Application\Expansion\CatalogueElement;
use App\Application\Expansion\ClassifiedElement;
use App\Application\Expansion\ExpansionSampleDraw;
use App\Domain\ValueObjects\ClassifiedType;
use App\Domain\ValueObjects\EvidenceSource;
use App\Domain\ValueObjects\ExpansionId;
use App\Domain\ValueObjects\ExpansionVerdict;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

function drawnElement(ClassifiedType $classifiedType, int $id, int $proposed = 3): ClassifiedElement
{
    return new ClassifiedElement(
        new CatalogueElement($classifiedType, $id, 'Element', 0),
        null,
        null,
        null,
        new ExpansionVerdict(new ExpansionId($proposed), EvidenceSource::Blizzard, false),
        null,
    );
}

/**
 * @param  list<ClassifiedElement>  $elements
 * @return list<int>
 */
function drawnIdentifiers(array $elements, Randomizer $randomizer = new Randomizer): array
{
    $draw = new ExpansionSampleDraw($randomizer);
    array_walk($elements, $draw->offer(...));
    $identifiers = array_map(fn (ClassifiedElement $classifiedElement): int => $classifiedElement->element->id, $draw->elements());
    sort($identifiers);

    return $identifiers;
}

test('ten elements of each type are drawn', function (): void {
    $draw = new ExpansionSampleDraw(new Randomizer);

    foreach (range(1, 40) as $id) {
        $draw->offer(drawnElement(ClassifiedType::Quest, $id));
        $draw->offer(drawnElement(ClassifiedType::Mount, $id));
    }

    $types = array_map(fn (ClassifiedElement $classifiedElement): string => $classifiedElement->element->type->value, $draw->elements());
    $keys = array_map(fn (ClassifiedElement $classifiedElement): string => $classifiedElement->element->type->value.$classifiedElement->element->id, $draw->elements());

    expect(array_count_values($types))->toBe(['quest' => 10, 'mount' => 10])
        ->and(array_unique($keys))->toHaveCount(20);
});

test('a type with ten elements or fewer gives them all', function (): void {
    expect(drawnIdentifiers(array_map(fn (int $id): ClassifiedElement => drawnElement(ClassifiedType::Pet, $id), range(1, 4))))->toBe([1, 2, 3, 4])
        ->and(drawnIdentifiers(array_map(fn (int $id): ClassifiedElement => drawnElement(ClassifiedType::Pet, $id), range(1, 10)), new Randomizer(new Xoshiro256StarStar(42))))->toBe(range(1, 10))
        ->and(drawnIdentifiers([]))->toBe([]);
});

test('an unclassified element is never drawn', function (): void {
    $elements = [...array_fill(0, 30, drawnElement(ClassifiedType::Quest, 1, ExpansionId::UNCLASSIFIED)), drawnElement(ClassifiedType::Quest, 2)];

    expect(drawnIdentifiers($elements))->toBe([2]);
});

test('every element has the same chance, wherever it comes', function (): void {
    $elements = array_map(fn (int $id): ClassifiedElement => drawnElement(ClassifiedType::Quest, $id), range(1, 20));
    $randomizer = new Randomizer(new Xoshiro256StarStar(42));
    $drawn = array_merge(...array_map(fn (): array => drawnIdentifiers($elements, $randomizer), range(1, 2000)));
    $times = array_count_values($drawn);

    expect($times)->toHaveCount(20)
        ->and(min($times))->toBeGreaterThan(900)
        ->and(max($times))->toBeLessThan(1100);
});
