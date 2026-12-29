<?php

declare(strict_types=1);

namespace App\Application\Returns;

/**
 * An unmeasured month comes before the first recorded visit: it has no value, not a zero.
 */
enum MonthStatus: string
{
    case Unmeasured = 'unmeasured';
    case Complete = 'complete';
    case Current = 'current';
}
