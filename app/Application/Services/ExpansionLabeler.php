<?php

declare(strict_types=1);

namespace App\Application\Services;

use App\Domain\ValueObjects\ExpansionId;

/**
 * Names an expansion in the language of the page. The expansions keep their English name in
 * both, the unclassified group is translated.
 */
final readonly class ExpansionLabeler
{
    private const string UNCLASSIFIED_KEY = 'sheet.collections.uncategorized_category';

    public function label(ExpansionId $expansionId): string
    {
        return $expansionId->value === ExpansionId::UNCLASSIFIED
            ? __(self::UNCLASSIFIED_KEY)
            : $expansionId->toString();
    }
}
