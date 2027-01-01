<?php

declare(strict_types=1);

use App\Domain\Services\ExpansionClassifier;
use App\Domain\ValueObjects\AttEvidence;
use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\ClientVersion;
use App\Domain\ValueObjects\EvidenceSource;
use App\Domain\ValueObjects\ExpansionId;
use App\Domain\ValueObjects\ExpansionVerdict;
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

function classifiedAchievement(int $achievement, BlizzardEvidence $blizzardEvidence, ?int $patch): ExpansionVerdict
{
    return new ExpansionClassifier()->classifyAchievement($achievement, $blizzardEvidence, new AttEvidence($patch, ['Zones']));
}

function silentCategory(): BlizzardEvidence
{
    return BlizzardEvidence::silentCategory(new ClientVersion('12.1.7.71586'));
}

test('the order of the identifiers settles an achievement when neither its category nor ATT names Draenor or Legion', function (int $achievement, ?int $patch, int $expansion): void {
    $verdict = classifiedAchievement($achievement, silentCategory(), $patch);

    expect($verdict->expansion->value)->toBe($expansion)
        ->and($verdict->source)->toBe(EvidenceSource::IdentifierOrder)
        ->and($verdict->isDisagreement)->toBeFalse();
})->with([
    'the last one of Draenor, ATT giving a later expansion' => [10397, 100002, ExpansionId::WARLORDS_OF_DRAENOR],
    'the first one of Legion, ATT giving a later expansion' => [10398, 100002, ExpansionId::LEGION],
    'the first identifier after Pandaria' => [8796, 50004, ExpansionId::WARLORDS_OF_DRAENOR],
    'ATT giving the expansion before Draenor' => [10052, 50004, ExpansionId::WARLORDS_OF_DRAENOR],
    'ATT giving the expansion after Legion' => [12021, 80001, ExpansionId::LEGION],
    'ATT knowing it without a date' => [10398, null, ExpansionId::LEGION],
]);

test('ATT wins with an expansion before Draenor when the identifier comes before Draenor too', function (int $achievement, int $patch, int $expansion): void {
    $verdict = classifiedAchievement($achievement, silentCategory(), $patch);

    expect($verdict->expansion->value)->toBe($expansion)
        ->and($verdict->source)->toBe(EvidenceSource::Att);
})->with([
    'Cataclysm' => [4912, 40003, ExpansionId::CATACLYSM],
    'the last identifier of Pandaria' => [8795, 50004, ExpansionId::MISTS_OF_PANDARIA],
]);

test('an identifier before Draenor is never forced into Draenor', function (?int $patch): void {
    $verdict = classifiedAchievement(4912, silentCategory(), $patch);

    expect($verdict->expansion->value)->toBe(ExpansionId::UNCLASSIFIED)
        ->and($verdict->source)->toBe(EvidenceSource::None);
})->with([
    'ATT giving an expansion after Legion' => [100002],
    'ATT giving no date' => [null],
]);

test('the order of the identifiers settles an achievement ATT does not know', function (): void {
    $verdict = new ExpansionClassifier()->classifyAchievement(10398, silentCategory(), null);

    expect($verdict->expansion->value)->toBe(ExpansionId::LEGION)
        ->and($verdict->source)->toBe(EvidenceSource::IdentifierOrder);
});

test('ATT wins over the order of the identifiers when it names Draenor or Legion', function (int $achievement, int $patch, int $expansion): void {
    $verdict = classifiedAchievement($achievement, silentCategory(), $patch);

    expect($verdict->expansion->value)->toBe($expansion)
        ->and($verdict->source)->toBe(EvidenceSource::Att);
})->with([
    'Legion against Draenor' => [9686, 70003, ExpansionId::LEGION],
    'Draenor against Legion' => [10398, 60002, ExpansionId::WARLORDS_OF_DRAENOR],
]);

test('the order of the identifiers says nothing of an achievement whose category names an expansion', function (): void {
    $verdict = classifiedAchievement(12021, BlizzardEvidence::undecided(new ClientVersion('7.3.5.25848')), 30100);

    expect($verdict->expansion->value)->toBe(ExpansionId::WRATH_OF_THE_LICH_KING)
        ->and($verdict->source)->toBe(EvidenceSource::Att);
});

test('an achievement unknown to Blizzard takes the date of ATT', function (): void {
    $verdict = new ExpansionClassifier()->classifyAchievement(10398, null, new AttEvidence(40003, ['Zones']));

    expect($verdict->expansion->value)->toBe(ExpansionId::CATACLYSM)
        ->and($verdict->source)->toBe(EvidenceSource::Att);
});

test('an achievement Blizzard dates keeps its proof and its disagreement', function (): void {
    $verdict = classifiedAchievement(10398, BlizzardEvidence::firstClient(new ClientVersion('3.4.5.63697')), 40003);

    expect($verdict->expansion->value)->toBe(ExpansionId::WRATH_OF_THE_LICH_KING)
        ->and($verdict->source)->toBe(EvidenceSource::Blizzard)
        ->and($verdict->isDisagreement)->toBeTrue();
});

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
