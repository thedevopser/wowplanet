<?php

declare(strict_types=1);

use App\Application\Player\PlayerCacheKeys;
use App\Application\Services\AccountScoreService;
use App\Domain\ValueObjects\ScoreWeights;

test('every key of a player is listed once, in every language', function (): void {
    $score = 'account_score:v'.ScoreWeights::VERSION.':'.AccountScoreService::RESULT_SHAPE.':42';

    expect(PlayerCacheKeys::for('42'))->toEqualCanonicalizing([
        'talebound_account:42:fr',
        'talebound_account:42:en',
        'weekly_activity:42:fr',
        'weekly_activity:42:en',
        'weekly_activity:pending:42:fr',
        'weekly_activity:pending:42:en',
        'account_todo:cross_character_job:42',
        $score,
        $score.':progress',
    ]);
});
