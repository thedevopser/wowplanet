<?php

declare(strict_types=1);

use App\Domain\Services\ExpansionClassifier;
use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\ClientVersion;
use App\Domain\ValueObjects\EvidenceSource;
use App\Domain\ValueObjects\ExpansionId;
use App\Domain\ValueObjects\RecipeTier;

test('an element dated by Blizzard takes the expansion of its proof', function (): void {
    $verdict = new ExpansionClassifier()->classify(BlizzardEvidence::firstClient(new ClientVersion('4.4.2.60895')));

    expect($verdict->expansion->value)->toBe(ExpansionId::CATACLYSM)
        ->and($verdict->source)->toBe(EvidenceSource::Blizzard);
});

test('an element without a date is unclassified', function (?BlizzardEvidence $blizzardEvidence): void {
    $verdict = new ExpansionClassifier()->classify($blizzardEvidence);

    expect($verdict->expansion->value)->toBe(ExpansionId::UNCLASSIFIED)
        ->and($verdict->source)->toBe(EvidenceSource::None);
})->with([
    'undecided' => [fn (): BlizzardEvidence => BlizzardEvidence::undecided(new ClientVersion('7.3.5.25848'))],
    'unknown to Blizzard' => [null],
]);

test('a recipe takes the expansion of its tier', function (): void {
    $verdict = new ExpansionClassifier()->classifyRecipe(new RecipeTier(2437, ExpansionId::CLASSIC));

    expect($verdict->expansion->value)->toBe(ExpansionId::CLASSIC)
        ->and($verdict->source)->toBe(EvidenceSource::Tier);
});

test('a recipe whose tier is not recognised is unclassified, never Classic', function (?RecipeTier $recipeTier): void {
    $verdict = new ExpansionClassifier()->classifyRecipe($recipeTier);

    expect($verdict->expansion->value)->toBe(ExpansionId::UNCLASSIFIED)
        ->and($verdict->source)->toBe(EvidenceSource::None);
})->with([
    'unknown to Blizzard' => [null],
    'no tier' => [fn (): RecipeTier => new RecipeTier(RecipeTier::NONE, null)],
    'a tier of no known expansion' => [fn (): RecipeTier => new RecipeTier(2999, 12)],
]);
