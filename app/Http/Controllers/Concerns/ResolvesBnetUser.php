<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Application\Player\CurrentPlayer;

trait ResolvesBnetUser
{
    private function getAuthenticatedUserId(): ?string
    {
        return resolve(CurrentPlayer::class)->id();
    }
}
