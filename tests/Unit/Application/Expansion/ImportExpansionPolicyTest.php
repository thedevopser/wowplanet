<?php

declare(strict_types=1);

use App\Application\Expansion\ElementClassifier;
use App\Application\Expansion\ImportExpansionPolicy;
use App\Domain\Services\ExpansionClassifier;
use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\ClassifiedType;
use App\Domain\ValueObjects\ClientVersion;
use App\Domain\ValueObjects\EvidenceMethod;
use App\Infrastructure\Expansion\CatalogueEvidence;
use App\Models\WowQuest;

function storedQuest(bool $isActive, ?string $source): WowQuest
{
    $wowQuest = new WowQuest(['id' => 42, 'is_active' => $isActive]);
    $wowQuest->origin_source = $source;

    return $wowQuest;
}

function isClassifiedByImport(?WowQuest $wowQuest, bool $isDated): bool
{
    $evidence = $isDated ? ['quest' => [42 => BlizzardEvidence::firstClient(new ClientVersion('4.4.2.60895'), EvidenceMethod::Client)]] : [];

    return new ImportExpansionPolicy(new ElementClassifier(new ExpansionClassifier))
        ->decide(ClassifiedType::Quest, 42, $wowQuest, new CatalogueEvidence($evidence, [], []))
        ->isClassified;
}

test('an import classifies what is new, what comes back and what evidence dates at last', function (?WowQuest $wowQuest, bool $isDated): void {
    expect(isClassifiedByImport($wowQuest, $isDated))->toBeTrue();
})->with([
    'new and dated' => [null, true],
    'new without evidence' => [null, false],
    'back from the former ranking' => [fn (): WowQuest => storedQuest(false, null), true],
    'back with an origin' => [fn (): WowQuest => storedQuest(false, 'blizzard'), true],
    'back without evidence' => [fn (): WowQuest => storedQuest(false, 'none'), false],
    'unproved and dated at last' => [fn (): WowQuest => storedQuest(true, 'none'), true],
]);

test('an import keeps the expansion of any other active element', function (?string $source, bool $isDated): void {
    expect(isClassifiedByImport(storedQuest(true, $source), $isDated))->toBeFalse();
})->with([
    'the former ranking' => [null, true],
    'the former ranking without evidence' => [null, false],
    'dated by Blizzard' => ['blizzard', true],
    'dated by ATT' => ['att', false],
    'still unproved' => ['none', false],
]);

test('the decision carries what the rule says of the element', function (): void {
    $importedExpansion = new ImportExpansionPolicy(new ElementClassifier(new ExpansionClassifier))->decide(
        ClassifiedType::Quest,
        42,
        null,
        new CatalogueEvidence(['quest' => [42 => BlizzardEvidence::firstClient(new ClientVersion('4.4.2.60895'), EvidenceMethod::Client)]], [], []),
    );

    expect($importedExpansion->classification->columns())->toBe([
        'expansion_id' => 3, 'origin_source' => 'blizzard', 'origin_method' => 'client', 'origin_version' => '4.4.2.60895',
        'origin_patch' => null, 'origin_tier_id' => null, 'origin_arrival' => null,
    ]);
});
