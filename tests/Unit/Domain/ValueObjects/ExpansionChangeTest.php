<?php

declare(strict_types=1);

use App\Domain\ValueObjects\ExpansionChange;
use App\Domain\ValueObjects\ExpansionId;

test('a change is named after the first case that fits', function (?int $current, int $proposed, ExpansionChange $expansionChange): void {
    expect(ExpansionChange::between($current, new ExpansionId($proposed)))->toBe($expansionChange);
})->with([
    'an expansion that does not exist' => [-3, 11, ExpansionChange::Invalid],
    'an expansion yet to come' => [12, 11, ExpansionChange::Invalid],
    'invalid before unclassified' => [-3, 99, ExpansionChange::Invalid],
    'no proof' => [0, 99, ExpansionChange::Unclassified],
    'still without a proof' => [99, 99, ExpansionChange::Unclassified],
    'neither expansion nor proof' => [null, 99, ExpansionChange::Unclassified],
    'dated out of the unclassified' => [99, 5, ExpansionChange::FirstDated],
    'dated without an expansion before' => [null, 0, ExpansionChange::FirstDated],
    'another expansion' => [0, 3, ExpansionChange::Moved],
    'the same expansion' => [3, 3, ExpansionChange::Unchanged],
    'the same first expansion' => [0, 0, ExpansionChange::Unchanged],
]);
