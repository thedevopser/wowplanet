<?php

declare(strict_types=1);

use App\Application\Player\RememberedCredential;

test('a generated credential survives its trip in the cookie', function (): void {
    $credential = RememberedCredential::generate();

    $read = RememberedCredential::tryFromCookie($credential->toCookie());

    expect($read?->selector)->toBe($credential->selector)
        ->and($read?->matches($credential->validatorHash()))->toBeTrue();
});

test('two credentials share neither selector nor validator', function (): void {
    $first = RememberedCredential::generate();
    $second = RememberedCredential::generate();

    expect($first->selector)->not->toBe($second->selector)
        ->and($first->matches($second->validatorHash()))->toBeFalse();
});

test('the hash is the sha-256 of the validator alone, which it never contains', function (): void {
    $credential = RememberedCredential::generate();
    [$selector, $validator] = explode(':', $credential->toCookie());

    expect($selector)->toBe($credential->selector)->toHaveLength(24)
        ->and($validator)->toHaveLength(64)
        ->and($credential->validatorHash())->toBe(hash('sha256', $validator))
        ->and($credential->validatorHash())->not->toBe($validator);
});

test('a cookie that is not a selector and a validator is no credential', function (string $cookie): void {
    expect(RememberedCredential::tryFromCookie($cookie))->toBeNull();
})->with([
    'empty' => [''],
    'no separator' => [str_repeat('a', 88)],
    'no validator' => [str_repeat('a', 24).':'],
    'no selector' => [':'.str_repeat('b', 64)],
    'selector too short' => [str_repeat('a', 23).':'.str_repeat('b', 64)],
    'validator too long' => [str_repeat('a', 24).':'.str_repeat('b', 65)],
    'upper case' => [str_repeat('A', 24).':'.str_repeat('b', 64)],
    'trailing new line' => [str_repeat('a', 24).':'.str_repeat('b', 64)."\n"],
    'text before' => ['x'.str_repeat('a', 24).':'.str_repeat('b', 64)],
]);
