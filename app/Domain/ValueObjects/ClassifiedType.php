<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

/**
 * The kinds of catalogue elements the evidence dates, in the order the report shows them.
 */
enum ClassifiedType: string
{
    case Quest = 'quest';

    case Achievement = 'achievement';

    case Appearance = 'appearance';

    case Mount = 'mount';

    case Pet = 'pet';

    case Recipe = 'recipe';
}
