<?php

declare(strict_types=1);

use App\Domain\Services\ClassicPresence;
use App\Domain\ValueObjects\ClientContents;
use App\Domain\ValueObjects\ClientHistory;
use App\Domain\ValueObjects\ClientVersion;
use App\Domain\ValueObjects\EvidenceMethod;
use App\Domain\ValueObjects\ExpansionId;

function classicHistory(): ClientHistory
{
    return ClientHistory::classic([
        new ClientContents(new ClientVersion('1.14.4.51829'), [11 => true]),
        new ClientContents(new ClientVersion('2.5.6.71321'), [11 => true, 22 => true]),
        new ClientContents(new ClientVersion('3.4.5.63697'), [11 => true, 22 => true, 33 => true]),
    ]);
}

test('an element is found by its own identifier', function (): void {
    $evidence = ClassicPresence::ofIdentifier(classicHistory())->evidenceFor(22);

    expect($evidence?->method)->toBe(EvidenceMethod::Client)
        ->and($evidence?->expansion?->value)->toBe(ExpansionId::BURNING_CRUSADE);
});

test('an element is found by its spell, never by its own identifier', function (): void {
    $presence = ClassicPresence::ofSpell(classicHistory(), [33 => 11, 11 => 44]);

    expect($presence->evidenceFor(33)?->method)->toBe(EvidenceMethod::Spell)
        ->and($presence->evidenceFor(33)?->expansion?->value)->toBe(ExpansionId::CLASSIC)
        ->and($presence->evidenceFor(33)?->version->value)->toBe('1.14.4.51829')
        ->and($presence->evidenceFor(11))->toBeNull()
        ->and($presence->evidenceFor(22))->toBeNull();
});

test('an element without a spell is found nowhere, even in a client that numbers one zero', function (): void {
    $history = ClientHistory::classic([new ClientContents(new ClientVersion('1.14.4.51829'), [0 => true])]);

    expect(ClassicPresence::ofSpell($history, [168 => 0])->evidenceFor(168))->toBeNull();
});

test('an appearance takes the oldest client that holds one of its items', function (): void {
    $presence = ClassicPresence::ofItems(classicHistory(), [7 => [33, 22], 8 => [44]]);

    expect($presence->evidenceFor(7)?->method)->toBe(EvidenceMethod::Item)
        ->and($presence->evidenceFor(7)?->version->value)->toBe('2.5.6.71321')
        ->and($presence->evidenceFor(8))->toBeNull()
        ->and($presence->evidenceFor(9))->toBeNull();
});
