<?php

declare(strict_types=1);

use App\Domain\ValueObjects\ClientVersion;
use App\Infrastructure\Expansion\ClientManifest;
use App\Infrastructure\Expansion\Exceptions\InvalidManifestException;

test('the manifest names the clients to read', function (): void {
    $manifest = ClientManifest::fromJson('{"retail":["7.3.5.25848","9.0.1.35917"],"classic":["1.14.4.51829"]}');

    expect(array_map(fn (ClientVersion $clientVersion): string => $clientVersion->value, $manifest->retail))->toBe(['7.3.5.25848', '9.0.1.35917'])
        ->and(array_map(fn (ClientVersion $clientVersion): string => $clientVersion->value, $manifest->classic))->toBe(['1.14.4.51829']);
});

test('a manifest that does not name its clients is refused', function (string $json): void {
    expect(fn (): ClientManifest => ClientManifest::fromJson($json))->toThrow(InvalidManifestException::class);
})->with([
    'no JSON' => ['retail: 7.3.5'],
    'no Classic list' => ['{"retail":["7.3.5.25848"]}'],
    'empty list' => ['{"retail":[],"classic":["1.14.4.51829"]}'],
    'a version that is no text' => ['{"retail":[7.3],"classic":["1.14.4.51829"]}'],
    'a cut version' => ['{"retail":["7.3.5"],"classic":["1.14.4.51829"]}'],
]);
