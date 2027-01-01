<?php

declare(strict_types=1);

use App\Domain\ValueObjects\EmptyAchievementsReason;
use App\Domain\ValueObjects\ExpansionId;

test('an expansion without achievements says why when there is a reason to', function (int $expansionId, ?EmptyAchievementsReason $emptyAchievementsReason): void {
    expect(EmptyAchievementsReason::for(new ExpansionId($expansionId), 0))->toBe($emptyAchievementsReason);
})->with([
    'older than the achievements' => [ExpansionId::CLASSIC, EmptyAchievementsReason::PredatesAchievements],
    'the last one before them' => [ExpansionId::BURNING_CRUSADE, EmptyAchievementsReason::PredatesAchievements],
    'the one that brought them' => [ExpansionId::WRATH_OF_THE_LICH_KING, null],
    'the latest' => [ExpansionId::MIDNIGHT, null],
    'the unclassified group' => [ExpansionId::UNCLASSIFIED, EmptyAchievementsReason::AllDated],
]);

test('an expansion that holds an achievement is not empty', function (int $expansionId): void {
    expect(EmptyAchievementsReason::for(new ExpansionId($expansionId), 1))->toBeNull();
})->with([ExpansionId::CLASSIC, ExpansionId::UNCLASSIFIED]);

test('a listing cannot hold a negative number of achievements', function (): void {
    EmptyAchievementsReason::for(new ExpansionId(ExpansionId::CLASSIC), -1);
})->throws(InvalidArgumentException::class);
