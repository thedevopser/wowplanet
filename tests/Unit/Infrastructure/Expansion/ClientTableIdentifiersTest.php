<?php

declare(strict_types=1);

use App\Infrastructure\Expansion\ClientTableIdentifiers;
use App\Infrastructure\Reference\Exceptions\MalformedSourceException;
use App\Infrastructure\Reference\Exceptions\MissingColumnException;

test('the identifiers of a client table are read from their column', function (): void {
    expect(ClientTableIdentifiers::read('QuestV2', "UniqueBitFlag,ID\n10,3\n11,7\n"))->toBe([3 => true, 7 => true]);
});

test('a table without its identifier column is refused', function (): void {
    expect(fn (): array => ClientTableIdentifiers::read('QuestV2', "<html>\nerror\n"))->toThrow(MissingColumnException::class);
});

test('a table that holds no usable identifier is refused', function (string $csv): void {
    expect(fn (): array => ClientTableIdentifiers::read('QuestV2', $csv))->toThrow(MalformedSourceException::class);
})->with([
    'header alone' => ["ID,UniqueBitFlag\n"],
    'text for an identifier' => ["ID,UniqueBitFlag\nabc,1\n"],
    'a short line' => ["UniqueBitFlag,ID\n1\n"],
]);
