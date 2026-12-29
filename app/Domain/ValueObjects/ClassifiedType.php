<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

/**
 * The kinds of catalogue elements the evidence dates.
 */
enum ClassifiedType: string
{
    case Quest = 'quest';
}
