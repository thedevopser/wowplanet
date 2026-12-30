<?php

declare(strict_types=1);

use App\Domain\Services\DraenorLegionOrder;
use App\Domain\ValueObjects\ExpansionId;

test('the identifier of an achievement places it in Draenor, then in Legion', function (int $achievement, int $expansion): void {
    expect(DraenorLegionOrder::expansionOf($achievement)->value)->toBe($expansion);
})->with([
    'the last one of Draenor' => [10397, ExpansionId::WARLORDS_OF_DRAENOR],
    'the first one of Legion' => [10398, ExpansionId::LEGION],
]);
