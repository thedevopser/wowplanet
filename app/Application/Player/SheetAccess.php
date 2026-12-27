<?php

declare(strict_types=1);

namespace App\Application\Player;

/**
 * What a character sheet answers to whoever opens it.
 */
enum SheetAccess: string
{
    case Granted = 'granted';
    case Anonymous = 'anonymous';
    case Refused = 'refused';
}
