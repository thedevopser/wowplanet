<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

/**
 * Where a proposed expansion comes from.
 */
enum EvidenceSource: string
{
    case Blizzard = 'blizzard';

    case Att = 'att';

    case Tier = 'tier';

    case IdentifierOrder = 'identifier_order';

    case None = 'none';
}
