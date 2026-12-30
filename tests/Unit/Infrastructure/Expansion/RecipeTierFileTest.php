<?php

declare(strict_types=1);

use App\Domain\ValueObjects\RecipeTier;
use App\Infrastructure\Expansion\Exceptions\UnreadableEvidenceException;
use App\Infrastructure\Expansion\RecipeTierFile;

const TIER_PATH = 'database/data/expansion-evidence/blizzard/recipe_tier.csv';

test('the tiers are written in the order of the recipes and read back the same', function (): void {
    $contents = new RecipeTierFile()->render([
        300 => new RecipeTier(2999, null),
        100 => new RecipeTier(2437, 0),
        200 => new RecipeTier(RecipeTier::NONE, null),
    ]);

    expect($contents)->toBe("id,tier_id,expansion\n100,2437,0\n200,0,\n300,2999,\n")
        ->and(new RecipeTierFile()->render(new RecipeTierFile()->parse($contents, TIER_PATH)))->toBe($contents);
});

test('a tier outside the known expansions is read, for the report to show it', function (): void {
    $tiers = new RecipeTierFile()->parse("id,tier_id,expansion\n100,2437,12\n101,2437,-4\n", TIER_PATH);

    expect($tiers[100]->declaredExpansion)->toBe(12)
        ->and($tiers[101]->declaredExpansion)->toBe(-4)
        ->and($tiers[100]->expansion())->toBeNull();
});

test('a file of tiers that breaks its format is refused by name', function (string $contents, string $reason): void {
    expect(fn (): array => new RecipeTierFile()->parse($contents, TIER_PATH))->toThrow(function (UnreadableEvidenceException $unreadableEvidenceException) use ($reason): void {
        expect($unreadableEvidenceException->path)->toBe(TIER_PATH)
            ->and($unreadableEvidenceException->getMessage())->toContain($reason);
    });
})->with([
    'empty' => ['', 'empty'],
    'unexpected header' => ["id,expansion,tier_id\n1,0,2437\n", 'header'],
    'missing column' => ["id,tier_id,expansion\n1,2437\n", 'line 2'],
    'extra column' => ["id,tier_id,expansion\n1,2437,0,0\n", 'line 2'],
    'tier that is no number' => ["id,tier_id,expansion\n1,classic,0\n", 'line 2'],
    'tier missing' => ["id,tier_id,expansion\n1,,0\n", 'line 2'],
    'expansion written otherwise' => ["id,tier_id,expansion\n1,2437,00\n", 'line 2'],
    'an expansion without a tier' => ["id,tier_id,expansion\n1,2437,0\n2,0,3\n", 'line 3'],
    'identifier twice' => ["id,tier_id,expansion\n1,2437,0\n1,2437,0\n", 'line 3'],
]);
