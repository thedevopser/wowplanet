<?php

declare(strict_types=1);

namespace App\Application\Expansion;

/**
 * The tabs of the page, as the address spells them.
 */
enum ReportView: string
{
    case Summary = 'summary';

    case Changes = 'changes';

    case Disagreements = 'disagreements';

    case DraenorLegion = 'draenor-legion';

    case Sample = 'sample';

    case Search = 'search';
}
