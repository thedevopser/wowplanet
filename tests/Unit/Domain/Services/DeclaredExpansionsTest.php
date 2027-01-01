<?php

declare(strict_types=1);

use App\Domain\Services\DeclaredExpansions;
use App\Domain\ValueObjects\ClientVersion;
use App\Domain\ValueObjects\EvidenceMethod;
use App\Domain\ValueObjects\ExpansionId;

function declaredByItems(int ...$expansions): ?int
{
    $items = array_keys($expansions);

    return DeclaredExpansions::ofItems(new ClientVersion('12.1.7.71586'), [7 => $items], $expansions)
        ->evidenceFor(7)
        ?->expansion
        ?->value;
}

test('an item only settles between Draenor and Legion', function (): void {
    expect(declaredByItems(ExpansionId::WARLORDS_OF_DRAENOR))->toBe(ExpansionId::WARLORDS_OF_DRAENOR)
        ->and(declaredByItems(ExpansionId::LEGION))->toBe(ExpansionId::LEGION)
        ->and(declaredByItems(ExpansionId::MISTS_OF_PANDARIA))->toBeNull()
        ->and(declaredByItems(ExpansionId::BATTLE_FOR_AZEROTH))->toBeNull()
        ->and(declaredByItems(ExpansionId::THE_WAR_WITHIN))->toBeNull()
        ->and(declaredByItems())->toBeNull();
});

test('the oldest item speaks for the appearance', function (): void {
    expect(declaredByItems(ExpansionId::LEGION, ExpansionId::WARLORDS_OF_DRAENOR))->toBe(ExpansionId::WARLORDS_OF_DRAENOR)
        ->and(declaredByItems(ExpansionId::LEGION, ExpansionId::CLASSIC))->toBeNull();
});

test('an item whose expansion does not exist says nothing', function (): void {
    expect(declaredByItems(-3, ExpansionId::LEGION))->toBe(ExpansionId::LEGION)
        ->and(declaredByItems(ExpansionId::UNCLASSIFIED, ExpansionId::LEGION))->toBe(ExpansionId::LEGION)
        ->and(declaredByItems(-3))->toBeNull();
});

test('an item the client no longer describes says nothing', function (): void {
    $declared = DeclaredExpansions::ofItems(new ClientVersion('12.1.7.71586'), [7 => [1, 2]], [2 => ExpansionId::LEGION]);

    expect($declared->evidenceFor(7)?->expansion?->value)->toBe(ExpansionId::LEGION)
        ->and($declared->evidenceFor(7)?->method)->toBe(EvidenceMethod::ItemExpansion)
        ->and($declared->evidenceFor(7)?->version->value)->toBe('12.1.7.71586')
        ->and($declared->evidenceFor(8))->toBeNull();
});

test('an appearance never speaks by the items of another one', function (): void {
    $declared = DeclaredExpansions::ofItems(
        new ClientVersion('12.1.7.71586'),
        [7 => [1], 8 => [2]],
        [1 => ExpansionId::LEGION, 2 => ExpansionId::WARLORDS_OF_DRAENOR],
    );

    expect($declared->evidenceFor(7)?->expansion?->value)->toBe(ExpansionId::LEGION)
        ->and($declared->evidenceFor(8)?->expansion?->value)->toBe(ExpansionId::WARLORDS_OF_DRAENOR);
});

test('a category that names no expansion is told from one that names another', function (): void {
    $silent = DeclaredExpansions::ofCategories(
        new ClientVersion('12.1.7.71586'),
        [3 => 14805, 4 => 95],
        [14805 => ExpansionId::BURNING_CRUSADE],
    )->evidenceFor(4);

    expect($silent?->method)->toBe(EvidenceMethod::SilentCategory)
        ->and($silent?->expansion)->toBeNull()
        ->and($silent?->version->value)->toBe('12.1.7.71586');
});

test('an achievement follows its category, for Draenor and Legion alone', function (): void {
    $declared = DeclaredExpansions::ofCategories(
        new ClientVersion('12.1.7.71586'),
        [1 => 15233, 2 => 15264, 3 => 14805],
        [15233 => ExpansionId::WARLORDS_OF_DRAENOR, 15264 => ExpansionId::LEGION, 14805 => ExpansionId::BURNING_CRUSADE],
    );

    expect($declared->evidenceFor(1)?->expansion?->value)->toBe(ExpansionId::WARLORDS_OF_DRAENOR)
        ->and($declared->evidenceFor(1)?->method)->toBe(EvidenceMethod::Category)
        ->and($declared->evidenceFor(2)?->expansion?->value)->toBe(ExpansionId::LEGION)
        ->and($declared->evidenceFor(3))->toBeNull()
        ->and($declared->evidenceFor(5))->toBeNull();
});
