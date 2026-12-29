<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

/**
 * How Blizzard's own files date an element, as spelled in the versioned evidence.
 */
enum EvidenceMethod: string
{
    case Client = 'client';

    case Undecided = 'undecided';
}
