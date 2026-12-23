<?php

declare(strict_types=1);

use App\Application\Seo\ListingIndexability;
use App\Application\Seo\RobotsDirective;

test('a listing is indexable from five items on', function (int $itemCount, bool $indexable): void {
    expect(ListingIndexability::isIndexable($itemCount))->toBe($indexable);
})->with([
    'empty' => [0, false],
    'one item' => [1, false],
    'four items' => [4, false],
    'five items' => [5, true],
    'a full catalogue' => [1200, true],
]);

test('the threshold is five items', function (): void {
    expect(ListingIndexability::MINIMUM_ITEMS)->toBe(5);
});

test('a listing too short for the index asks not to be indexed', function (): void {
    expect(ListingIndexability::robotsFor(4))->toBe(RobotsDirective::NoIndex)
        ->and(ListingIndexability::robotsFor(5))->toBe(RobotsDirective::Indexable);
});

test('a negative item count is refused', function (): void {
    expect(fn (): bool => ListingIndexability::isIndexable(-1))
        ->toThrow(InvalidArgumentException::class, 'A listing cannot hold -1 items.');
});
