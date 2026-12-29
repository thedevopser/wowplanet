<?php

declare(strict_types=1);

namespace App\Application\Returns;

/**
 * The month a feature of the initiative went live. The pull request that ships the feature
 * declares it here, with the translation key of its short label.
 */
final readonly class ReturnsMilestone
{
    public function __construct(
        public string $month,
        public string $label,
    ) {}

    /**
     * @return list<self>
     */
    public static function declared(): array
    {
        return [];
    }
}
