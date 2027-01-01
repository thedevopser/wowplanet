<?php

declare(strict_types=1);

use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\ClientVersion;
use App\Domain\ValueObjects\EvidenceMethod;
use App\Domain\ValueObjects\ExpansionId;

test('a presence dates by the version of its client, whatever was looked for', function (EvidenceMethod $evidenceMethod): void {
    $evidence = BlizzardEvidence::firstClient(new ClientVersion('2.5.6.71321'), $evidenceMethod);

    expect($evidence->method)->toBe($evidenceMethod)
        ->and($evidence->expansion?->value)->toBe(ExpansionId::BURNING_CRUSADE);
})->with([EvidenceMethod::Client, EvidenceMethod::Spell, EvidenceMethod::Item]);

test('a method cannot carry what it does not prove', function (Closure $evidence): void {
    expect($evidence)->toThrow(InvalidArgumentException::class);
})->with([
    'a presence that reads no presence' => [fn (): BlizzardEvidence => BlizzardEvidence::firstClient(new ClientVersion('2.5.6.71321'), EvidenceMethod::Category)],
    'an undecided presence' => [fn (): BlizzardEvidence => BlizzardEvidence::firstClient(new ClientVersion('2.5.6.71321'), EvidenceMethod::Undecided)],
    'a silent category that declares' => [fn (): BlizzardEvidence => BlizzardEvidence::declared(new ClientVersion('12.1.7.71586'), EvidenceMethod::SilentCategory, new ExpansionId(ExpansionId::LEGION))],
    'a silent presence' => [fn (): BlizzardEvidence => BlizzardEvidence::firstClient(new ClientVersion('12.1.7.71586'), EvidenceMethod::SilentCategory)],
    'a declaration by presence' => [fn (): BlizzardEvidence => BlizzardEvidence::declared(new ClientVersion('12.1.7.71586'), EvidenceMethod::Spell, new ExpansionId(ExpansionId::LEGION))],
    'a declaration outside Draenor and Legion' => [fn (): BlizzardEvidence => BlizzardEvidence::declared(new ClientVersion('12.1.7.71586'), EvidenceMethod::Category, new ExpansionId(ExpansionId::BATTLE_FOR_AZEROTH))],
]);
