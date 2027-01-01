<?php

declare(strict_types=1);

use App\Application\Expansion\ElementClassifier;
use App\Domain\Services\ExpansionClassifier;
use App\Domain\ValueObjects\AttEvidence;
use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\ClassifiedType;
use App\Domain\ValueObjects\ClientVersion;
use App\Domain\ValueObjects\EvidenceMethod;
use App\Domain\ValueObjects\ExpansionId;
use App\Domain\ValueObjects\RecipeTier;
use App\Infrastructure\Expansion\CatalogueEvidence;

/**
 * The expansion proposed for the element 42, then the six columns of its origin.
 *
 * @return list<int|string|null>
 */
function justified(ClassifiedType $classifiedType, ?BlizzardEvidence $blizzardEvidence = null, ?AttEvidence $attEvidence = null, ?RecipeTier $recipeTier = null, int $id = 42): array
{
    $classification = new ElementClassifier(new ExpansionClassifier)->classify($classifiedType, $id, new CatalogueEvidence(
        $blizzardEvidence instanceof BlizzardEvidence ? [$classifiedType->value => [$id => $blizzardEvidence]] : [],
        $recipeTier instanceof RecipeTier ? [$id => $recipeTier] : [],
        $attEvidence instanceof AttEvidence ? [$classifiedType->value => [$id => $attEvidence]] : [],
    ));

    return [$classification->verdict->expansion->value, ...array_values($classification->origin->columns())];
}

function cataclysmClientEvidence(EvidenceMethod $evidenceMethod = EvidenceMethod::Client): BlizzardEvidence
{
    return BlizzardEvidence::firstClient(new ClientVersion('4.4.2.60895'), $evidenceMethod);
}

function silentAchievementEvidence(): BlizzardEvidence
{
    return BlizzardEvidence::silentCategory(new ClientVersion('12.1.7.71586'));
}

function undecidedClientEvidence(): BlizzardEvidence
{
    return BlizzardEvidence::undecided(new ClientVersion('7.3.5.25848'));
}

test('the columns of an origin carry the names of the table', function (): void {
    $classification = new ElementClassifier(new ExpansionClassifier)->classify(ClassifiedType::Quest, 42, new CatalogueEvidence([], [], []));

    expect(array_keys($classification->origin->columns()))->toBe([
        'origin_source', 'origin_method', 'origin_version', 'origin_patch', 'origin_tier_id', 'origin_arrival',
    ]);
});

test('an element keeps the evidence that gives its expansion, and no other', function (Closure $evidence, array $expected): void {
    expect(justified(...$evidence()))->toBe($expected);
})->with([
    'a client' => [fn (): array => [ClassifiedType::Quest, cataclysmClientEvidence()], [3, 'blizzard', 'client', '4.4.2.60895', null, null, null]],
    'a spell' => [fn (): array => [ClassifiedType::Mount, cataclysmClientEvidence(EvidenceMethod::Spell)], [3, 'blizzard', 'spell', '4.4.2.60895', null, null, null]],
    'Blizzard over ATT' => [fn (): array => [ClassifiedType::Quest, cataclysmClientEvidence(), new AttEvidence(50001, ['Zones'])], [3, 'blizzard', 'client', '4.4.2.60895', null, null, null]],
    'a category' => [
        fn (): array => [ClassifiedType::Achievement, BlizzardEvidence::declared(new ClientVersion('12.1.7.71586'), EvidenceMethod::Category, new ExpansionId(ExpansionId::LEGION))],
        [6, 'blizzard', 'category', '12.1.7.71586', null, null, null],
    ],
    'ATT alone' => [fn (): array => [ClassifiedType::Quest, null, new AttEvidence(40003, ['Zones'])], [3, 'att', 'oldest_patch', null, 40003, null, null]],
    'ATT where Blizzard is undecided' => [fn (): array => [ClassifiedType::Quest, undecidedClientEvidence(), new AttEvidence(70003, ['Zones'])], [6, 'att', 'oldest_patch', null, 70003, null, null]],
    'nothing' => [fn (): array => [ClassifiedType::Quest], [99, 'none', null, null, null, null, null]],
    'sources without a date' => [fn (): array => [ClassifiedType::Quest, undecidedClientEvidence(), new AttEvidence(null, ['Unsorted'])], [99, 'none', null, null, null, null, null]],
]);

test('an achievement goes through its own rule', function (): void {
    expect(justified(ClassifiedType::Achievement, silentAchievementEvidence(), new AttEvidence(100002, ['Zones']), id: 10398))
        ->toBe([6, 'identifier_order', 'silent_category', '12.1.7.71586', null, null, null])
        ->and(justified(ClassifiedType::Achievement, silentAchievementEvidence(), new AttEvidence(60002, ['Zones']), id: 10398))
        ->toBe([5, 'att', 'oldest_patch', null, 60002, null, null])
        ->and(justified(ClassifiedType::Achievement, silentAchievementEvidence(), id: 4912))
        ->toBe([99, 'none', null, null, null, null, null]);
});

test('a recipe keeps its tier and what dates its arrival', function (Closure $evidence, array $expected): void {
    expect(justified(ClassifiedType::Recipe, ...$evidence()))->toBe($expected);
})->with([
    'arrival dated by Blizzard' => [fn (): array => [cataclysmClientEvidence(), new AttEvidence(50001, ['Craftables']), new RecipeTier(2437, 0)], [0, 'tier', 'client', '4.4.2.60895', null, 2437, 3]],
    'arrival dated by ATT' => [fn (): array => [undecidedClientEvidence(), new AttEvidence(90001, ['Craftables']), new RecipeTier(2437, 0)], [0, 'tier', 'oldest_patch', null, 90001, 2437, 8]],
    'arrival dated by nothing' => [fn (): array => [undecidedClientEvidence(), new AttEvidence(null, ['Craftables']), new RecipeTier(2437, 0)], [0, 'tier', null, null, null, 2437, null]],
    'no tier at Blizzard' => [fn (): array => [cataclysmClientEvidence(), null, new RecipeTier(0, null)], [99, 'none', 'client', '4.4.2.60895', null, 0, 3]],
    'a tier of no known expansion' => [fn (): array => [null, new AttEvidence(90001, ['Craftables']), new RecipeTier(2999, 12)], [99, 'none', 'oldest_patch', null, 90001, 2999, 8]],
    'a tier missing from the evidence' => [fn (): array => [cataclysmClientEvidence()], [99, 'none', 'client', '4.4.2.60895', null, null, 3]],
]);

test('only a recipe reads the tiers', function (): void {
    expect(justified(ClassifiedType::Quest, cataclysmClientEvidence(), recipeTier: new RecipeTier(2437, 0)))
        ->toBe([3, 'blizzard', 'client', '4.4.2.60895', null, null, null]);
});
