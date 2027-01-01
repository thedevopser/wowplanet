<?php

declare(strict_types=1);

use App\Application\Expansion\DraenorLegionAnswer;
use App\Domain\ValueObjects\ExpansionId;

test('the answer of ATT is told from the one of the identifiers', function (?int $att, int $byIdentifier, DraenorLegionAnswer $answer): void {
    expect(DraenorLegionAnswer::between($att, new ExpansionId($byIdentifier)))->toBe($answer);
})->with([
    'both Draenor' => [5, 5, DraenorLegionAnswer::Same],
    'both Legion' => [6, 6, DraenorLegionAnswer::Same],
    'Legion against Draenor' => [6, 5, DraenorLegionAnswer::Other],
    'Draenor against Legion' => [5, 6, DraenorLegionAnswer::Other],
    'an earlier expansion' => [4, 5, DraenorLegionAnswer::Neither],
    'a later expansion' => [7, 6, DraenorLegionAnswer::Neither],
    'no date' => [null, 5, DraenorLegionAnswer::Neither],
]);
