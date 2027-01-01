<?php

declare(strict_types=1);

use App\Domain\ValueObjects\ClientVersion;
use App\Domain\ValueObjects\ExpansionId;

test('a client carries the expansion of its major version', function (string $version, int $expansion): void {
    expect(new ClientVersion($version)->expansion()->value)->toBe($expansion);
})->with([
    'Classic' => ['1.14.4.51829', ExpansionId::CLASSIC],
    'Cataclysm Classic' => ['4.4.2.60895', ExpansionId::CATACLYSM],
    'Shadowlands' => ['9.0.1.35917', ExpansionId::SHADOWLANDS],
    'Midnight' => ['12.1.7.71586', ExpansionId::MIDNIGHT],
]);

test('a version without its four numbers is refused', function (string $version): void {
    expect(fn (): ClientVersion => new ClientVersion($version))->toThrow(InvalidArgumentException::class, $version);
})->with([
    'no build' => ['4.4.2'],
    'a fifth number' => ['4.4.2.60895.1'],
    'a prefix' => ['v4.4.2.60895'],
    'a trailing line break' => ["4.4.2.60895\n"],
    'letters' => ['4.4.x.60895'],
]);

test('a version of no known expansion is refused', function (string $version): void {
    expect(fn (): ClientVersion => new ClientVersion($version))->toThrow(InvalidArgumentException::class);
})->with(['before the first' => ['0.5.3.3368'], 'after the last' => ['13.0.1.80000']]);

test('versions compare number by number', function (): void {
    expect(new ClientVersion('9.2.7.45745')->compareTo(new ClientVersion('10.0.0.46181')))->toBeLessThan(0)
        ->and(new ClientVersion('10.0.0.46181')->compareTo(new ClientVersion('9.2.7.45745')))->toBeGreaterThan(0)
        ->and(new ClientVersion('9.2.7.45745')->compareTo(new ClientVersion('9.2.7.45745')))->toBe(0);
});
