<?php

declare(strict_types=1);

namespace App\Domain\Services;

use App\Domain\ValueObjects\BlizzardEvidence;

/**
 * A way to date an element that was already there in the first archives of the Retail client.
 */
interface ArchivedElementLookup
{
    public function evidenceFor(int $identifier): ?BlizzardEvidence;
}
