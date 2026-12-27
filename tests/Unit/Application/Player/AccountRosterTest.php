<?php

declare(strict_types=1);

use App\Application\Player\AccountRoster;
use App\Application\Player\RosterCharacter;

function rosterCharacter(string $name, string $realmSlug): RosterCharacter
{
    return new RosterCharacter(id: 1, name: $name, realm: 'Realm', realmSlug: $realmSlug, level: 80, classId: 7, raceId: 2, faction: 'HORDE');
}

test('an empty roster owns nothing', function (): void {
    $accountRoster = new AccountRoster([]);

    expect($accountRoster->isEmpty())->toBeTrue()
        ->and($accountRoster->owns('hyjal', 'thrall'))->toBeFalse();
});

test('a roster owns its characters whatever the case of the realm and the name', function (): void {
    $accountRoster = new AccountRoster([rosterCharacter('Thrall', 'hyjal'), rosterCharacter('Jaina', 'kirin-tor')]);

    expect($accountRoster->isEmpty())->toBeFalse()
        ->and($accountRoster->owns('HYJAL', 'thrall'))->toBeTrue()
        ->and($accountRoster->owns('kirin-tor', 'JAINA'))->toBeTrue()
        ->and($accountRoster->owns('hyjal', 'jaina'))->toBeFalse();
});

test('a roster lists its characters in the order they were stored', function (): void {
    $thrall = rosterCharacter('Thrall', 'hyjal');
    $jaina = rosterCharacter('Jaina', 'kirin-tor');

    expect(new AccountRoster([$thrall, $jaina])->all())->toBe([$thrall, $jaina]);
});

test('a roster tells the realm from the name', function (): void {
    $accountRoster = new AccountRoster([rosterCharacter('Thrall', 'hyjal')]);

    expect($accountRoster->owns('hyja', 'lthrall'))->toBeFalse()
        ->and($accountRoster->owns('thrall', 'hyjal'))->toBeFalse();
});

test('a roster is stored as one entry per character', function (): void {
    $accountRoster = new AccountRoster([
        new RosterCharacter(101, 'Thrall', 'Hyjal', 'hyjal', 80, 7, 2, 'HORDE'),
        new RosterCharacter(202, 'Jaina', 'Kirin Tor', 'kirin-tor', 70, 8, 1, 'ALLIANCE'),
    ]);

    expect($accountRoster->toStored())->toBe([
        ['id' => 101, 'name' => 'Thrall', 'realm' => 'Hyjal', 'realmSlug' => 'hyjal', 'level' => 80, 'classId' => 7, 'raceId' => 2, 'faction' => 'HORDE'],
        ['id' => 202, 'name' => 'Jaina', 'realm' => 'Kirin Tor', 'realmSlug' => 'kirin-tor', 'level' => 70, 'classId' => 8, 'raceId' => 1, 'faction' => 'ALLIANCE'],
    ]);
});

test('a roster names its highest characters first, by name at the same level', function (): void {
    $character = fn (string $name, int $level): RosterCharacter => new RosterCharacter(1, $name, 'Hyjal', 'hyjal', $level, 7, 2, 'HORDE');
    $accountRoster = new AccountRoster([
        $character('Zuljin', 90),
        $character('Baine', 12),
        $character('arthas', 90),
        $character('Jaina', 90),
        $character('Thrall', 80),
    ]);

    expect(array_column($accountRoster->highestLevels(3), 'name'))->toBe(['arthas', 'Jaina', 'Zuljin'])
        ->and(array_column($accountRoster->highestLevels(9), 'name'))->toBe(['arthas', 'Jaina', 'Zuljin', 'Thrall', 'Baine']);
});

test('an empty roster has no highest character', function (): void {
    expect(new AccountRoster([])->highestLevels(3))->toBe([]);
});
