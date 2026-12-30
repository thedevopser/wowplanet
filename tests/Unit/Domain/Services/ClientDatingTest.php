<?php

declare(strict_types=1);

use App\Domain\Services\ClassicPresence;
use App\Domain\Services\ClientDating;
use App\Domain\Services\DeclaredExpansions;
use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\ClientContents;
use App\Domain\ValueObjects\ClientHistory;
use App\Domain\ValueObjects\ClientVersion;
use App\Domain\ValueObjects\EvidenceMethod;
use App\Domain\ValueObjects\ExpansionId;

const IN_BASELINE_ONLY = 100;

const IN_BASELINE_AND_CATACLYSM = 200;

const IN_BASELINE_AND_SEVERAL_CLASSICS = 300;

const NEW_IN_SHADOWLANDS = 400;

const IN_CLASSIC_ONLY = 500;

function clientContents(string $version, int ...$identifiers): ClientContents
{
    return new ClientContents(new ClientVersion($version), array_fill_keys($identifiers, true));
}

/**
 * @return array<int, BlizzardEvidence>
 */
function datedClients(): array
{
    $baseline = [IN_BASELINE_ONLY, IN_BASELINE_AND_CATACLYSM, IN_BASELINE_AND_SEVERAL_CLASSICS];

    return new ClientDating(
        ClientHistory::retail([
            clientContents('9.2.7.45745', NEW_IN_SHADOWLANDS, ...$baseline),
            clientContents('7.3.5.26972', ...$baseline),
            clientContents('9.0.1.35917', NEW_IN_SHADOWLANDS, ...$baseline),
            clientContents('7.3.5.25848', ...$baseline),
            clientContents('8.0.1.26926', ...$baseline),
        ]),
        ClassicPresence::ofIdentifier(ClientHistory::classic([
            clientContents('4.4.2.60895', IN_BASELINE_AND_CATACLYSM, IN_BASELINE_AND_SEVERAL_CLASSICS),
            clientContents('1.14.4.51829', IN_CLASSIC_ONLY),
            clientContents('3.4.5.63697', IN_BASELINE_AND_SEVERAL_CLASSICS),
            clientContents('2.5.6.71321', IN_CLASSIC_ONLY),
        ])),
    )->evidence();
}

test('an identifier absent from the first archives takes the first client that holds it', function (): void {
    $evidence = datedClients()[NEW_IN_SHADOWLANDS];

    expect($evidence->expansion?->value)->toBe(ExpansionId::SHADOWLANDS)
        ->and($evidence->version->value)->toBe('9.0.1.35917')
        ->and($evidence->method)->toBe(EvidenceMethod::Client);
});

test('an identifier of the first archives takes the first Classic client that holds it', function (): void {
    expect(datedClients()[IN_BASELINE_AND_CATACLYSM]->version->value)->toBe('4.4.2.60895')
        ->and(datedClients()[IN_BASELINE_AND_CATACLYSM]->expansion?->value)->toBe(ExpansionId::CATACLYSM)
        ->and(datedClients()[IN_BASELINE_AND_SEVERAL_CLASSICS]->expansion?->value)->toBe(ExpansionId::WRATH_OF_THE_LICH_KING);
});

test('an identifier of the first archives held by no Classic client stays undecided', function (): void {
    $evidence = datedClients()[IN_BASELINE_ONLY];

    expect($evidence->method)->toBe(EvidenceMethod::Undecided)
        ->and($evidence->expansion)->toBeNull()
        ->and($evidence->version->value)->toBe('7.3.5.25848');
});

test('an identifier no Retail client holds has no evidence', function (): void {
    expect(array_keys(datedClients()))->toEqualCanonicalizing([
        IN_BASELINE_ONLY,
        IN_BASELINE_AND_CATACLYSM,
        IN_BASELINE_AND_SEVERAL_CLASSICS,
        NEW_IN_SHADOWLANDS,
    ]);
});

test('the lookups are tried in their order, and none speaks for what is newer than the archives', function (): void {
    $inEveryLookup = 10;
    $declaredOnly = 20;
    $new = 30;
    $latest = new ClientVersion('8.0.1.26926');
    $items = [$inEveryLookup => [1], $declaredOnly => [2], $new => [1]];

    $evidence = new ClientDating(
        ClientHistory::retail([clientContents('7.3.5.25848', $inEveryLookup, $declaredOnly), clientContents($latest->value, $new)]),
        ClassicPresence::ofItems(ClientHistory::classic([clientContents('1.14.4.51829', 1)]), $items),
        DeclaredExpansions::ofItems($latest, $items, [1 => ExpansionId::LEGION, 2 => ExpansionId::LEGION]),
    )->evidence();

    expect($evidence[$inEveryLookup]->method)->toBe(EvidenceMethod::Item)
        ->and($evidence[$declaredOnly]->method)->toBe(EvidenceMethod::ItemExpansion)
        ->and($evidence[$new]->method)->toBe(EvidenceMethod::Client)
        ->and($evidence[$new]->expansion?->value)->toBe(ExpansionId::BATTLE_FOR_AZEROTH);
});
