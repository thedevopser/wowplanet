<?php

declare(strict_types=1);

namespace App\Application\Player;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A player opened the site for the first time on a calendar day of Paris. Listeners run
 * during the page request unless they are queued.
 */
final readonly class PlayerVisitDayRecorded implements ShouldDispatchAfterCommit
{
    /**
     * @param  string  $visitedOn  Y-m-d, in Paris
     */
    public function __construct(
        public string $bnetUserId,
        public string $visitedOn,
    ) {}
}
