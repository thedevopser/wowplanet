<?php

declare(strict_types=1);

use App\Domain\ValueObjects\ExpansionId;
use App\Domain\ValueObjects\RecipeTier;

test('a tier gives its expansion, from the original game to the latest one', function (int $expansion): void {
    expect(new RecipeTier(2437, $expansion)->expansion()?->value)->toBe($expansion);
})->with([ExpansionId::CLASSIC, ExpansionId::BATTLE_FOR_AZEROTH, ExpansionId::MIDNIGHT]);

test('a tier outside the known expansions is not recognised', function (?int $expansion): void {
    expect(new RecipeTier(2437, $expansion)->expansion())->toBeNull();
})->with(['before the first' => -4, 'after the last' => 12, 'the unclassified bucket' => 99, 'none given' => null]);

test('a recipe without a tier cannot claim an expansion', function (): void {
    expect(new RecipeTier(RecipeTier::NONE, null)->expansion())->toBeNull()
        ->and(fn (): RecipeTier => new RecipeTier(RecipeTier::NONE, 3))->toThrow(InvalidArgumentException::class, 'Expansion declared without a recipe tier: 3')
        ->and(fn (): RecipeTier => new RecipeTier(-1, 3))->toThrow(InvalidArgumentException::class, 'Invalid recipe tier: -1');
});
