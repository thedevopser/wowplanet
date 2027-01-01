<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

use InvalidArgumentException;

/**
 * The profession tier Blizzard files a recipe under. The expansion is kept as read: a tier of
 * no known expansion must show, not pass for the original game.
 */
final readonly class RecipeTier
{
    // @pest-mutate-ignore
    public const int NONE = 0;

    public function __construct(
        public int $id,
        public ?int $declaredExpansion,
    ) {
        if ($this->id < self::NONE) {
            throw new InvalidArgumentException('Invalid recipe tier: '.$this->id);
        }

        if ($this->id === self::NONE && $this->declaredExpansion !== null) {
            throw new InvalidArgumentException('Expansion declared without a recipe tier: '.$this->declaredExpansion);
        }
    }

    public function expansion(): ?ExpansionId
    {
        return $this->declaredExpansion !== null && ExpansionId::isReleased($this->declaredExpansion)
            ? new ExpansionId($this->declaredExpansion)
            : null;
    }
}
