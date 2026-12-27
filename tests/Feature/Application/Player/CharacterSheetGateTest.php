<?php

declare(strict_types=1);

use App\Application\Player\CharacterSheetGate;
use App\Application\Player\SheetAccess;
use App\Infrastructure\Blizzard\BlizzardApiClient;
use Illuminate\Support\Facades\Session;

beforeEach(function (): void {
    // Any call to Blizzard fails: ownership is decided on the stored characters alone.
    $this->mock(BlizzardApiClient::class);
});

test('a visitor is asked to log in, whatever the character', function (): void {
    expect(resolve(CharacterSheetGate::class)->accessTo('hyjal', 'thrall'))->toBe(SheetAccess::Anonymous);
});

test('a player opens the sheet of a character of the account, whatever the case', function (string $realm, string $name): void {
    Session::put(ownerSession('hyjal', 'Thrall'));

    expect(resolve(CharacterSheetGate::class)->accessTo($realm, $name))->toBe(SheetAccess::Granted);
})->with([['hyjal', 'thrall'], ['HYJAL', 'THRALL']]);

test('a player is refused the sheet of a character outside the account', function (string $realm, string $name): void {
    Session::put(ownerSession('hyjal', 'Thrall'));

    expect(resolve(CharacterSheetGate::class)->accessTo($realm, $name))->toBe(SheetAccess::Refused);
})->with(['another name' => ['hyjal', 'arthas'], 'the same name elsewhere' => ['dalaran', 'thrall']]);

test('a player whose characters were never read owns none', function (): void {
    Session::put(playerSession());

    expect(resolve(CharacterSheetGate::class)->accessTo('hyjal', 'thrall'))->toBe(SheetAccess::Refused);
});

test('a session whose player was deleted is a visitor again', function (): void {
    Session::put('bnet_user_id', '404');

    expect(resolve(CharacterSheetGate::class)->accessTo('hyjal', 'thrall'))->toBe(SheetAccess::Anonymous);
});
