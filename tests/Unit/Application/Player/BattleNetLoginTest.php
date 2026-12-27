<?php

declare(strict_types=1);

use App\Application\Player\BattleNetLogin;
use Carbon\CarbonImmutable;

test('a Battle.net login needs the account id and the user token', function (string $bnetUserId, string $userToken): void {
    expect(fn (): BattleNetLogin => new BattleNetLogin($bnetUserId, 'Thrall#1234', $userToken, CarbonImmutable::now()))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'no account id' => ['', 'user-token'],
    'no user token' => ['12345', ''],
]);

test('a Battle.net login keeps what Battle.net answered', function (): void {
    $expiresAt = CarbonImmutable::parse('2026-12-27 20:00:00');

    $battleNetLogin = new BattleNetLogin('12345', null, 'user-token', $expiresAt);

    expect($battleNetLogin->bnetUserId)->toBe('12345')
        ->and($battleNetLogin->battleTag)->toBeNull()
        ->and($battleNetLogin->userToken)->toBe('user-token')
        ->and($battleNetLogin->tokenExpiresAt)->toBe($expiresAt);
});
