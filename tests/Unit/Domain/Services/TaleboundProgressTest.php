<?php

declare(strict_types=1);

use App\Domain\Exceptions\InvalidTaleboundCatalogueException;
use App\Domain\Services\TaleboundProgress;
use App\Domain\ValueObjects\TaleboundRewardKind;

/**
 * @param  list<int>  $mounts
 * @param  list<int>  $pets
 * @param  list<int>  $toys
 * @param  list<int>  $titles
 * @return list<array{kind: TaleboundRewardKind, id: int}>
 */
function catalogue(array $mounts = [], array $pets = [], array $toys = [], array $titles = []): array
{
    $entries = [];
    foreach ([[TaleboundRewardKind::Mount, $mounts], [TaleboundRewardKind::Pet, $pets], [TaleboundRewardKind::Toy, $toys], [TaleboundRewardKind::Title, $titles]] as [$kind, $ids]) {
        foreach ($ids as $id) {
            $entries[] = ['kind' => $kind, 'id' => $id];
        }
    }

    return $entries;
}

/**
 * @param  list<array{kind: TaleboundRewardKind, available: bool, owned: int, total: int, owned_ids: list<int>, missing_ids: list<int>}>  $progress
 * @return array{kind: TaleboundRewardKind, available: bool, owned: int, total: int, owned_ids: list<int>, missing_ids: list<int>}
 */
function progressOf(array $progress, TaleboundRewardKind $taleboundRewardKind): array
{
    foreach ($progress as $kindProgress) {
        if ($kindProgress['kind'] === $taleboundRewardKind) {
            return $kindProgress;
        }
    }

    throw new RuntimeException('No progress for '.$taleboundRewardKind->value);
}

test('it counts what is owned against the catalogue of each kind and lists what is missing', function (): void {
    $progress = (new TaleboundProgress)->assess(
        catalogue(mounts: [3000, 3134, 3135], toys: [1790, 1793]),
        ['mount' => [3134, 6, 3000], 'pet' => [], 'toy' => [1793], 'title' => []],
    );

    expect(progressOf($progress, TaleboundRewardKind::Mount))->toBe([
        'kind' => TaleboundRewardKind::Mount,
        'available' => true,
        'owned' => 2,
        'total' => 3,
        'owned_ids' => [3000, 3134],
        'missing_ids' => [3135],
    ])->and(progressOf($progress, TaleboundRewardKind::Toy))->toMatchArray([
        'owned' => 1,
        'total' => 2,
        'owned_ids' => [1793],
        'missing_ids' => [1790],
    ]);
});

test('it gives one progress per kind, in the order of the kinds, even for a kind the catalogue lacks', function (): void {
    $progress = (new TaleboundProgress)->assess(catalogue(mounts: [3000]), ['mount' => [], 'pet' => [], 'toy' => [], 'title' => []]);

    expect(array_column($progress, 'kind'))->toBe(TaleboundRewardKind::cases())
        ->and(progressOf($progress, TaleboundRewardKind::Title))->toMatchArray(['available' => true, 'owned' => 0, 'total' => 0, 'missing_ids' => []]);
});

test('a kind whose possessions could not be read is unavailable, its total known, nothing claimed missing', function (): void {
    $progress = (new TaleboundProgress)->assess(catalogue(titles: [811, 812]), ['mount' => [], 'pet' => [], 'toy' => [], 'title' => null]);

    expect(progressOf($progress, TaleboundRewardKind::Title))->toBe([
        'kind' => TaleboundRewardKind::Title,
        'available' => false,
        'owned' => 0,
        'total' => 2,
        'owned_ids' => [],
        'missing_ids' => [],
    ]);
});

test('a kind left out of the possessions is unavailable too', function (): void {
    $progress = (new TaleboundProgress)->assess(catalogue(toys: [1793]), ['mount' => [], 'pet' => [], 'title' => []]);

    expect(progressOf($progress, TaleboundRewardKind::Toy)['available'])->toBeFalse();
});

test('an id owned twice counts once', function (): void {
    $progress = (new TaleboundProgress)->assess(catalogue(pets: [5171]), ['mount' => [], 'pet' => [5171, 5171], 'toy' => [], 'title' => []]);

    expect(progressOf($progress, TaleboundRewardKind::Pet))->toMatchArray(['owned' => 1, 'owned_ids' => [5171]]);
});

test('the same id under two kinds is two rewards', function (): void {
    $progress = (new TaleboundProgress)->assess(
        [['kind' => TaleboundRewardKind::Mount, 'id' => 7], ['kind' => TaleboundRewardKind::Title, 'id' => 7]],
        ['mount' => [7], 'pet' => [], 'toy' => [], 'title' => []],
    );

    expect(progressOf($progress, TaleboundRewardKind::Mount)['owned'])->toBe(1)
        ->and(progressOf($progress, TaleboundRewardKind::Title))->toMatchArray(['owned' => 0, 'missing_ids' => [7]]);
});

test('a catalogue holding the same reward twice is refused', function (): void {
    (new TaleboundProgress)->assess(
        [['kind' => TaleboundRewardKind::Toy, 'id' => 1793], ['kind' => TaleboundRewardKind::Toy, 'id' => 1793]],
        ['mount' => [], 'pet' => [], 'toy' => [], 'title' => []],
    );
})->throws(InvalidTaleboundCatalogueException::class, 'The Talebound catalogue holds toy 1793 twice.');
