<?php

declare(strict_types=1);

use App\Domain\Services\ExpansionClassifier;
use App\Domain\ValueObjects\AttEvidence;
use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\ClientVersion;
use App\Domain\ValueObjects\EvidenceSource;
use App\Domain\ValueObjects\ExpansionId;
use App\Domain\ValueObjects\RecipeTier;

test('an element dated by Blizzard takes the expansion of its proof', function (): void {
    $verdict = new ExpansionClassifier()->classify(BlizzardEvidence::firstClient(new ClientVersion('4.4.2.60895')), null);

    expect($verdict->expansion->value)->toBe(ExpansionId::CATACLYSM)
        ->and($verdict->source)->toBe(EvidenceSource::Blizzard);
});

test('an element without a date is unclassified', function (?BlizzardEvidence $blizzardEvidence, ?AttEvidence $attEvidence): void {
    $verdict = new ExpansionClassifier()->classify($blizzardEvidence, $attEvidence);

    expect($verdict->expansion->value)->toBe(ExpansionId::UNCLASSIFIED)
        ->and($verdict->source)->toBe(EvidenceSource::None);
})->with([
    'undecided' => [fn (): BlizzardEvidence => BlizzardEvidence::undecided(new ClientVersion('7.3.5.25848')), null],
    'unknown everywhere' => [null, null],
    'known to ATT without a patch' => [null, fn (): AttEvidence => new AttEvidence(null, ['Unsorted'])],
]);

test('ATT dates what Blizzard does not', function (?BlizzardEvidence $blizzardEvidence): void {
    $verdict = new ExpansionClassifier()->classify($blizzardEvidence, new AttEvidence(40003, ['Zones']));

    expect($verdict->expansion->value)->toBe(ExpansionId::CATACLYSM)
        ->and($verdict->source)->toBe(EvidenceSource::Att)
        ->and($verdict->isDisagreement)->toBeFalse();
})->with([
    'unknown to Blizzard' => [null],
    'undecided, which contradicts nothing' => [fn (): BlizzardEvidence => BlizzardEvidence::undecided(new ClientVersion('7.3.5.25848'))],
]);

test('Blizzard wins over ATT, and their disagreement shows', function (?int $patch, bool $disagreement): void {
    $verdict = new ExpansionClassifier()->classify(
        BlizzardEvidence::firstClient(new ClientVersion('3.4.5.63697')),
        new AttEvidence($patch, ['Zones']),
    );

    expect($verdict->expansion->value)->toBe(ExpansionId::WRATH_OF_THE_LICH_KING)
        ->and($verdict->source)->toBe(EvidenceSource::Blizzard)
        ->and($verdict->isDisagreement)->toBe($disagreement);
})->with([
    'another expansion' => [40003, true],
    'another patch of the same one' => [30300, false],
    'no patch' => [null, false],
]);

test('a recipe takes the expansion of its tier', function (): void {
    $verdict = new ExpansionClassifier()->classifyRecipe(new RecipeTier(2437, ExpansionId::CLASSIC), null, null);

    expect($verdict->expansion->value)->toBe(ExpansionId::CLASSIC)
        ->and($verdict->source)->toBe(EvidenceSource::Tier);
});

test('a recipe whose tier is not recognised is unclassified, never Classic', function (?RecipeTier $recipeTier): void {
    $verdict = new ExpansionClassifier()->classifyRecipe($recipeTier, null, new AttEvidence(40003, ['Craftables']));

    expect($verdict->expansion->value)->toBe(ExpansionId::UNCLASSIFIED)
        ->and($verdict->source)->toBe(EvidenceSource::None);
})->with([
    'unknown to Blizzard' => [null],
    'no tier' => [fn (): RecipeTier => new RecipeTier(RecipeTier::NONE, null)],
    'a tier of no known expansion' => [fn (): RecipeTier => new RecipeTier(2999, 12)],
]);

test('a recipe stays at its tier when the sources disagree on its arrival', function (): void {
    $verdict = new ExpansionClassifier()->classifyRecipe(
        new RecipeTier(2437, ExpansionId::CLASSIC),
        BlizzardEvidence::firstClient(new ClientVersion('8.0.1.26926')),
        new AttEvidence(90001, ['Craftables']),
    );

    expect($verdict->expansion->value)->toBe(ExpansionId::CLASSIC)
        ->and($verdict->source)->toBe(EvidenceSource::Tier)
        ->and($verdict->isDisagreement)->toBeTrue();
});

test('an element arrived when Blizzard says, or else when ATT says', function (?BlizzardEvidence $blizzardEvidence, ?AttEvidence $attEvidence, ?int $arrival): void {
    expect(new ExpansionClassifier()->arrival($blizzardEvidence, $attEvidence)?->value)->toBe($arrival);
})->with([
    'both' => [fn (): BlizzardEvidence => BlizzardEvidence::firstClient(new ClientVersion('8.0.1.26926')), fn (): AttEvidence => new AttEvidence(90001, ['Zones']), 7],
    'undecided by Blizzard' => [fn (): BlizzardEvidence => BlizzardEvidence::undecided(new ClientVersion('7.3.5.25848')), fn (): AttEvidence => new AttEvidence(60002, ['Zones']), 5],
    'nothing' => [null, null, null],
]);
