<?php

declare(strict_types=1);

use App\Domain\Exceptions\IncompleteClientHistoryException;
use App\Domain\ValueObjects\ClientContents;
use App\Domain\ValueObjects\ClientHistory;
use App\Domain\ValueObjects\ClientVersion;
use App\Domain\ValueObjects\ExpansionId;

/**
 * @param  list<string>  $versions
 * @return list<ClientContents>
 */
function clientsHolding(array $versions, int ...$identifiers): array
{
    return array_map(
        fn (string $version): ClientContents => new ClientContents(new ClientVersion($version), array_fill_keys($identifiers, true)),
        $versions,
    );
}

test('the clients are read from the oldest to the latest, whatever their order', function (): void {
    $history = ClientHistory::retail(clientsHolding(['9.0.1.35917', '7.3.5.26972', '8.0.1.26926', '7.3.5.25848'], 1));

    expect(array_map(fn (ClientContents $clientContents): string => $clientContents->version->value, $history->clients))
        ->toBe(['7.3.5.25848', '7.3.5.26972', '8.0.1.26926', '9.0.1.35917']);
});

test('the first client that holds one of the identifiers is found', function (): void {
    $history = ClientHistory::classic([
        ...clientsHolding(['3.4.5.63697'], 10, 20),
        ...clientsHolding(['1.14.4.51829'], 30),
        ...clientsHolding(['2.5.6.71321'], 20),
    ]);

    expect($history->firstHolding([10])?->value)->toBe('3.4.5.63697')
        ->and($history->firstHolding([10, 20])?->value)->toBe('2.5.6.71321')
        ->and($history->firstHolding([40]))->toBeNull()
        ->and($history->firstHolding([]))->toBeNull();
});

test('a history may start later than the original game, and forgets the clients before', function (): void {
    $history = ClientHistory::classic(
        clientsHolding(['1.14.4.51829', '2.5.6.71321', '3.4.5.63697', '4.4.2.60895'], 10),
        new ExpansionId(ExpansionId::WRATH_OF_THE_LICH_KING),
    );

    expect($history->firstHolding([10])?->value)->toBe('3.4.5.63697');
});

test('a history with a missing expansion is refused, it would date its elements too late', function (Closure $history): void {
    expect($history)->toThrow(IncompleteClientHistoryException::class);
})->with([
    'no first archive' => [fn (): ClientHistory => ClientHistory::retail(clientsHolding(['8.0.1.26926'], 1))],
    'a hole in Retail' => [fn (): ClientHistory => ClientHistory::retail(clientsHolding(['7.3.5.25848', '9.0.1.35917'], 1))],
    'no Retail client' => [fn (): ClientHistory => ClientHistory::retail([])],
    'no original game' => [fn (): ClientHistory => ClientHistory::classic(clientsHolding(['2.5.6.71321'], 1))],
    'a hole in Classic' => [fn (): ClientHistory => ClientHistory::classic(clientsHolding(['1.14.4.51829', '3.4.5.63697'], 1))],
    'no Classic client' => [fn (): ClientHistory => ClientHistory::classic([])],
    'nothing where a later history starts' => [fn (): ClientHistory => ClientHistory::classic(
        clientsHolding(['1.14.4.51829', '4.4.2.60895'], 1),
        new ExpansionId(ExpansionId::WRATH_OF_THE_LICH_KING),
    )],
]);

test('the refusal names the first version to pin', function (): void {
    expect(fn (): ClientHistory => ClientHistory::classic(clientsHolding(['1.14.4.51829', '5.5.4.71317'], 1)))
        ->toThrow(IncompleteClientHistoryException::class, 'No Classic client pinned for the major version 2.')
        ->and(fn (): ClientHistory => ClientHistory::retail([]))
        ->toThrow(IncompleteClientHistoryException::class, 'No Retail client pinned for the major version 7.');
});
