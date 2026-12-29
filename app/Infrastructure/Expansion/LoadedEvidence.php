<?php

declare(strict_types=1);

namespace App\Infrastructure\Expansion;

use App\Domain\ValueObjects\BlizzardEvidence;

/**
 * The evidence as read from the versioned files, with the fingerprint of what was read.
 */
final readonly class LoadedEvidence
{
    /**
     * @param  array<int, BlizzardEvidence>  $quests
     */
    public function __construct(
        public array $quests,
        public string $fingerprint,
    ) {}
}
