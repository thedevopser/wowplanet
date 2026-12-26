<?php

declare(strict_types=1);

use App\Application\Player\AccountRoster;
use App\Application\Player\RosterCharacter;
use App\Models\Casts\AccountRosterCast;
use App\Models\Player;

const STORED_THRALL = ['id' => 1, 'name' => 'Thrall', 'realm' => 'Hyjal', 'realmSlug' => 'hyjal', 'level' => 80, 'classId' => 7, 'raceId' => 2, 'faction' => 'HORDE'];

function readRoster(string $stored): AccountRoster
{
    return (new AccountRosterCast)->get(new Player, 'characters', $stored, []);
}

test('a roster reads back what it stores', function (): void {
    $accountRoster = new AccountRoster([new RosterCharacter(1, 'Thrall', 'Hyjal', 'hyjal', 80, 7, 2, 'HORDE')]);

    $stored = (new AccountRosterCast)->set(new Player, 'characters', $accountRoster, []);

    expect(json_decode($stored, true))->toBe([STORED_THRALL])
        ->and(readRoster($stored)->all())->toEqual($accountRoster->all());
});

test('an empty column is an empty roster', function (): void {
    expect(readRoster('[]')->isEmpty())->toBeTrue();
});

test('a stored roster that is not a list of entries is broken', function (string $stored): void {
    expect(fn (): AccountRoster => readRoster($stored))->toThrow(UnexpectedValueException::class);
})->with([
    'an object' => [json_encode(['id' => 1])],
    'an entry that is not an object' => ['[1]'],
    'not json' => ['{'],
]);

test('a stored entry missing a field is a broken roster', function (string $field): void {
    $entry = STORED_THRALL;
    unset($entry[$field]);

    expect(fn (): AccountRoster => readRoster(json_encode([$entry])))->toThrow(UnexpectedValueException::class, sprintf('"%s"', $field));
})->with(array_keys(STORED_THRALL));

test('a stored entry whose field has the wrong type is a broken roster', function (string $field): void {
    $entry = STORED_THRALL;
    $entry[$field] = is_int($entry[$field]) ? (string) $entry[$field] : 7;

    expect(fn (): AccountRoster => readRoster(json_encode([$entry])))->toThrow(UnexpectedValueException::class, sprintf('"%s"', $field));
})->with(array_keys(STORED_THRALL));

test('a column holding no text reads as an empty roster', function (): void {
    expect((new AccountRosterCast)->get(new Player, 'characters', null, [])->isEmpty())->toBeTrue();
});

test('only a roster can be stored', function (): void {
    expect(fn (): string => (new AccountRosterCast)->set(new Player, 'characters', ['Thrall'], []))->toThrow(InvalidArgumentException::class);
});
