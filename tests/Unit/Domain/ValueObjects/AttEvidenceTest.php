<?php

declare(strict_types=1);

use App\Domain\ValueObjects\AttEvidence;
use App\Domain\ValueObjects\ExpansionId;

test('a patch gives the expansion it belongs to', function (int $patch, int $expansion): void {
    expect(new AttEvidence($patch, ['Zones'])->expansion?->value)->toBe($expansion);
})->with([
    'the first one' => [10001, ExpansionId::CLASSIC],
    'the launch of an expansion' => [40003, ExpansionId::CATACLYSM],
    'the last patch of an expansion' => [70305, ExpansionId::LEGION],
    'the latest one' => [120105, ExpansionId::MIDNIGHT],
]);

test('an element known without a patch has no expansion', function (): void {
    expect(new AttEvidence(null, ['Unsorted'])->expansion)->toBeNull();
});

test('a patch of no released expansion is refused', function (int $patch): void {
    expect(fn (): AttEvidence => new AttEvidence($patch, ['Zones']))->toThrow(InvalidArgumentException::class, 'Patch of no released expansion: '.$patch);
})->with([0, 9999, 130000, 1000000]);

test('the filing is sorted, without repeating a file', function (): void {
    expect(new AttEvidence(null, ['Zones', 'Holidays', 'Zones'])->filing)->toBe(['Holidays', 'Zones']);
});

test('a filing that could break the file is refused', function (array $filing, string $message): void {
    expect(fn (): AttEvidence => new AttEvidence(null, $filing))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'none' => [[], 'Invalid filing: '],
    'a comma' => [['Zones', 'a,b'], 'Invalid filing: Zones|a,b'],
    'a separator' => [['a|b'], 'Invalid filing: a|b'],
    'a blank' => [[''], 'Invalid filing: '],
]);

test('an element filed twice keeps its oldest patch and both files', function (?int $one, ?int $other, ?int $kept): void {
    $merged = new AttEvidence($one, ['Zones'])->mergedWith(new AttEvidence($other, ['Holidays']));

    expect($merged->patch)->toBe($kept)
        ->and($merged->filing)->toBe(['Holidays', 'Zones']);
})->with([
    'the first is older' => [40003, 70300, 40003],
    'the second is older' => [70300, 40003, 40003],
    'only the first is dated' => [40003, null, 40003],
    'only the second is dated' => [null, 40003, 40003],
    'none is dated' => [null, null, null],
]);
