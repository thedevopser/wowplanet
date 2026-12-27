<?php

declare(strict_types=1);

namespace App\Application\Player;

use App\Application\Services\AccountScoreService;
use App\Domain\ValueObjects\ScoreWeights;
use App\Http\Localization\AppLocale;

/**
 * The only place where a cache key naming a player is built: a key missing from `for()`
 * would outlive the deletion of its player.
 */
final readonly class PlayerCacheKeys
{
    /**
     * @return list<string>
     */
    public static function for(string $bnetUserId): array
    {
        $keys = [
            self::pendingCrossCharacterJob($bnetUserId),
            self::accountScore($bnetUserId),
            self::accountScoreProgress($bnetUserId),
        ];

        foreach (AppLocale::cases() as $appLocale) {
            $keys[] = self::talebound($bnetUserId, $appLocale);
            $keys[] = self::week($bnetUserId, $appLocale);
            $keys[] = self::pendingWeekJob($bnetUserId, $appLocale);
        }

        return $keys;
    }

    public static function talebound(string $bnetUserId, AppLocale $appLocale): string
    {
        return $appLocale->scopedCacheKey('talebound_account:'.$bnetUserId);
    }

    public static function week(string $bnetUserId, AppLocale $appLocale): string
    {
        return $appLocale->scopedCacheKey('weekly_activity:'.$bnetUserId);
    }

    public static function pendingWeekJob(string $bnetUserId, AppLocale $appLocale): string
    {
        return $appLocale->scopedCacheKey('weekly_activity:pending:'.$bnetUserId);
    }

    public static function pendingCrossCharacterJob(string $bnetUserId): string
    {
        return 'account_todo:cross_character_job:'.$bnetUserId;
    }

    /**
     * The version of the formula and the shape of the result are part of the key: changing
     * either one leaves the former results unread.
     */
    public static function accountScore(string $bnetUserId): string
    {
        return 'account_score:v'.ScoreWeights::VERSION.':'.AccountScoreService::RESULT_SHAPE.':'.$bnetUserId;
    }

    public static function accountScoreProgress(string $bnetUserId): string
    {
        return self::accountScore($bnetUserId).':progress';
    }
}
