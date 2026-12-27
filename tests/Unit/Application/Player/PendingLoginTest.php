<?php

declare(strict_types=1);

use App\Application\Player\LoginOrigin;
use App\Application\Player\LoginTrigger;
use App\Application\Player\PendingLogin;
use App\Application\Seo\ListingCollection;

const ACCOUNT_HOME = '/en/my-account';

function pendingLogin(?string $from = null, ?string $list = null, ?string $trigger = null, ?string $return = null, ?string $remember = null): PendingLogin
{
    return PendingLogin::fromQuery($from, $list, $trigger, $return, $remember, ACCOUNT_HOME);
}

test('a login without parameters comes from elsewhere, is a plain login and names no return', function (): void {
    $pendingLogin = pendingLogin();

    expect($pendingLogin->origin)->toBe(LoginOrigin::Other)
        ->and($pendingLogin->databaseList)->toBeNull()
        ->and($pendingLogin->trigger)->toBe(LoginTrigger::Login)
        ->and($pendingLogin->returnPath)->toBeNull();
});

test('a login started from a database list keeps the list', function (): void {
    $pendingLogin = pendingLogin(from: 'database', list: 'mounts');

    expect($pendingLogin->origin)->toBe(LoginOrigin::Database)
        ->and($pendingLogin->databaseList)->toBe(ListingCollection::Mounts);
});

test('a login started from the database without a list keeps none', function (): void {
    expect(pendingLogin(from: 'database')->databaseList)->toBeNull();
});

test('a list is kept only for a login started from the database', function (string $from): void {
    expect(pendingLogin(from: $from, list: 'mounts')->databaseList)->toBeNull();
})->with(['character', 'account', 'other']);

test('an unknown origin is read as elsewhere', function (string $from): void {
    expect(pendingLogin(from: $from)->origin)->toBe(LoginOrigin::Other);
})->with(['hack', 'DATABASE', ' database', '']);

test('an unknown trigger is read as a plain login', function (string $trigger): void {
    expect(pendingLogin(trigger: $trigger)->trigger)->toBe(LoginTrigger::Login);
})->with(['x', 'REFRESH', '']);

test('a refresh is recognised', function (): void {
    expect(pendingLogin(trigger: 'refresh')->trigger)->toBe(LoginTrigger::Refresh);
});

test('an unknown list is dropped', function (string $list): void {
    expect(pendingLogin(from: 'database', list: $list)->databaseList)->toBeNull();
})->with(['y', 'Mounts', '']);

test('a relative path of the site is kept as the return', function (string $return): void {
    expect(pendingLogin(return: $return)->returnPath)->toBe($return);
})->with(['/base-de-donnees/montures', '/', '/mon-compte/score?dimension=quests']);

test('a return outside the site leads back to the account home', function (string $return): void {
    expect(pendingLogin(return: $return)->returnPath)->toBe(ACCOUNT_HOME);
})->with(['//evil.example', '/\\evil.example', 'https://evil.example/phish', 'mon-compte', '']);

test('a login is remembered only when its link says so', function (?string $remember, bool $expected): void {
    expect(pendingLogin(remember: $remember)->remember)->toBe($expected);
})->with([
    'checked' => ['1', true],
    'absent' => [null, false],
    'zero' => ['0', false],
    'empty' => ['', false],
    'padded' => ['01', false],
    'text' => ['true', false],
]);
