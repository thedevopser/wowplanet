<?php

declare(strict_types=1);

use App\Application\Returns\ReachedThreshold;
use App\Application\Returns\ReturnsObjective;

test('each objective carries the thresholds of the initiative', function (ReturnsObjective $returnsObjective, int $passable, int $good): void {
    expect($returnsObjective->passable())->toBe($passable)
        ->and($returnsObjective->good())->toBe($good);
})->with([
    'returning accounts' => [ReturnsObjective::ReturningAccounts, 5, 12],
    'active accounts' => [ReturnsObjective::ActiveAccounts, 50, 65],
    'logins from the database' => [ReturnsObjective::DatabaseLogins, 5, 15],
]);

test('only the active accounts have a baseline', function (): void {
    expect(ReturnsObjective::ActiveAccounts->baseline())->toBe(['value' => 42, 'on' => '2026-12-26'])
        ->and(ReturnsObjective::ReturningAccounts->baseline())->toBeNull()
        ->and(ReturnsObjective::DatabaseLogins->baseline())->toBeNull();
});

test('a threshold is reached from its very value', function (int $value, ReachedThreshold $reachedThreshold): void {
    expect(ReturnsObjective::ReturningAccounts->reachedBy($value))->toBe($reachedThreshold);
})->with([
    [0, ReachedThreshold::Below],
    [4, ReachedThreshold::Below],
    [5, ReachedThreshold::Passable],
    [11, ReachedThreshold::Passable],
    [12, ReachedThreshold::Good],
    [40, ReachedThreshold::Good],
]);
