<?php

declare(strict_types=1);

use App\Domain\Exceptions\IncompleteClientHistoryException;
use App\Domain\Services\ClientDating;
use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\ClientContents;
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
 * @return array{list<ClientContents>, list<ClientContents>}
 */
function pinnedClients(): array
{
    $baseline = [IN_BASELINE_ONLY, IN_BASELINE_AND_CATACLYSM, IN_BASELINE_AND_SEVERAL_CLASSICS];

    return [
        [
            clientContents('9.2.7.45745', NEW_IN_SHADOWLANDS, ...$baseline),
            clientContents('7.3.5.26972', ...$baseline),
            clientContents('9.0.1.35917', NEW_IN_SHADOWLANDS, ...$baseline),
            clientContents('7.3.5.25848', ...$baseline),
            clientContents('8.0.1.26926', ...$baseline),
        ],
        [
            clientContents('4.4.2.60895', IN_BASELINE_AND_CATACLYSM, IN_BASELINE_AND_SEVERAL_CLASSICS),
            clientContents('1.14.4.51829', IN_CLASSIC_ONLY),
            clientContents('3.4.5.63697', IN_BASELINE_AND_SEVERAL_CLASSICS),
            clientContents('2.5.6.71321', IN_CLASSIC_ONLY),
        ],
    ];
}

/**
 * @return array<int, BlizzardEvidence>
 */
function datedClients(): array
{
    return new ClientDating(...pinnedClients())->evidence();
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

test('a history with a missing expansion is refused, it would date its elements too late', function (array $retail, array $classic): void {
    expect(fn (): ClientDating => new ClientDating(
        array_map(clientContents(...), $retail),
        array_map(clientContents(...), $classic),
    ))->toThrow(IncompleteClientHistoryException::class);
})->with([
    'no first archive' => [['8.0.1.26926'], ['1.14.4.51829']],
    'a hole in Retail' => [['7.3.5.25848', '9.0.1.35917'], ['1.14.4.51829']],
    'no original game' => [['7.3.5.25848'], ['2.5.6.71321']],
    'a hole in Classic' => [['7.3.5.25848'], ['1.14.4.51829', '3.4.5.63697']],
    'no Retail client' => [[], ['1.14.4.51829']],
    'no Classic client' => [['7.3.5.25848'], []],
]);
