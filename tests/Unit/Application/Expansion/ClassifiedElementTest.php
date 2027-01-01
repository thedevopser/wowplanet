<?php

declare(strict_types=1);

use App\Application\Expansion\CatalogueElement;
use App\Application\Expansion\ClassifiedElement;
use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\ClassifiedType;
use App\Domain\ValueObjects\ClientVersion;
use App\Domain\ValueObjects\EvidenceSource;
use App\Domain\ValueObjects\ExpansionId;
use App\Domain\ValueObjects\ExpansionVerdict;

function classifiedElement(
    ClassifiedType $classifiedType = ClassifiedType::Quest,
    ?int $current = 3,
    int $proposed = 3,
    EvidenceSource $evidenceSource = EvidenceSource::Blizzard,
    bool $isDisagreement = false,
    ?int $arrival = null,
    ?BlizzardEvidence $blizzardEvidence = null,
): ClassifiedElement {
    return new ClassifiedElement(
        new CatalogueElement($classifiedType, 42, 'Element', $current),
        $blizzardEvidence,
        null,
        null,
        new ExpansionVerdict(new ExpansionId($proposed), $evidenceSource, $isDisagreement),
        $arrival === null ? null : new ExpansionId($arrival),
    );
}

function undecidedEvidence(): BlizzardEvidence
{
    return BlizzardEvidence::undecided(new ClientVersion('7.3.5.25848'));
}

test('what the maintainer has to read is listed', function (ClassifiedElement $classifiedElement): void {
    expect($classifiedElement->isListed())->toBeTrue();
})->with([
    'moved' => [fn (): ClassifiedElement => classifiedElement(current: 0)],
    'invalid' => [fn (): ClassifiedElement => classifiedElement(current: -3)],
    'unclassified' => [fn (): ClassifiedElement => classifiedElement(proposed: 99, evidenceSource: EvidenceSource::None)],
    'dated twice differently' => [fn (): ClassifiedElement => classifiedElement(isDisagreement: true)],
    'a recipe arrived outside its tier' => [fn (): ClassifiedElement => classifiedElement(ClassifiedType::Recipe, evidenceSource: EvidenceSource::Tier, arrival: 9)],
    'an achievement of a silent category' => [fn (): ClassifiedElement => classifiedElement(ClassifiedType::Achievement, current: 99, proposed: 6, evidenceSource: EvidenceSource::IdentifierOrder, blizzardEvidence: BlizzardEvidence::silentCategory(new ClientVersion('12.1.7.71586')))],
    'an achievement between Draenor and Legion' => [fn (): ClassifiedElement => classifiedElement(ClassifiedType::Achievement, current: 99, proposed: 6, evidenceSource: EvidenceSource::Att, blizzardEvidence: undecidedEvidence())],
]);

test('the others are only counted', function (ClassifiedElement $classifiedElement): void {
    expect($classifiedElement->isListed())->toBeFalse();
})->with([
    'unchanged' => [fn (): ClassifiedElement => classifiedElement()],
    'dated for the first time' => [fn (): ClassifiedElement => classifiedElement(current: null, arrival: 3)],
    'a recipe arrived with its tier' => [fn (): ClassifiedElement => classifiedElement(ClassifiedType::Recipe, evidenceSource: EvidenceSource::Tier, arrival: 3)],
    'a recipe whose arrival is unknown' => [fn (): ClassifiedElement => classifiedElement(ClassifiedType::Recipe, evidenceSource: EvidenceSource::Tier)],
    'an achievement already classified' => [fn (): ClassifiedElement => classifiedElement(ClassifiedType::Achievement, blizzardEvidence: undecidedEvidence())],
    'an achievement Blizzard dates' => [fn (): ClassifiedElement => classifiedElement(ClassifiedType::Achievement, current: 99, blizzardEvidence: BlizzardEvidence::firstClient(new ClientVersion('4.4.2.60895')))],
    'an achievement unknown to Blizzard' => [fn (): ClassifiedElement => classifiedElement(ClassifiedType::Achievement, current: 99)],
    'a quest left undecided' => [fn (): ClassifiedElement => classifiedElement(current: 99, blizzardEvidence: undecidedEvidence())],
]);

test('an element is known by its type and its identifier', function (): void {
    expect(classifiedElement(ClassifiedType::Mount)->key())->toBe('mount:42');
});

test('the elements that share their expansions and their source are counted together', function (): void {
    expect(classifiedElement()->countKey())->toBe('quest:3:3:blizzard')
        ->and(classifiedElement(current: null, evidenceSource: EvidenceSource::Att)->countKey())->toBe('quest::3:att');
});
