<?php

declare(strict_types=1);

use App\Domain\Services\TaleboundSource;

test('a source text naming the game mode marks a Talebound reward', function (string $sourceText): void {
    expect((new TaleboundSource)->matches($sourceText))->toBeTrue();
})->with([
    'mount' => ['|cFFFFD200Talebound|r'],
    'pet' => ['|cFFFFD200Vendor: Talebound|r '],
    'pet with a line break' => ['|cFFFFD200Vendor: Talebound|r |n'],
    'toy' => ['|cFFFFD200Game Mode: |rTalebound'],
    'plain text' => ['Talebound'],
]);

test('a source text that does not name the game mode marks nothing', function (string $sourceText): void {
    expect((new TaleboundSource)->matches($sourceText))->toBeFalse();
})->with([
    'empty' => [''],
    'another vendor' => ['|cFFFFD200Vendor: |rTrading Post'],
    'inside another word' => ['|cFFFFD200Vendor: Taleboundless|r'],
    'glued to a prefix' => ['Untalebound'],
    'another case' => ['|cFFFFD200TALEBOUND|r'],
]);

test('a colour code glued to the name does not hide the game mode', function (): void {
    expect((new TaleboundSource)->matches('|cff00ff00Talebound|r'))->toBeTrue();
});
