<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use App\Domain\ValueObjects\TaleboundRewardKind;
use InvalidArgumentException;

class InvalidTaleboundCatalogueException extends InvalidArgumentException
{
    public static function duplicate(TaleboundRewardKind $taleboundRewardKind, int $id): self
    {
        return new self(sprintf('The Talebound catalogue holds %s %d twice.', $taleboundRewardKind->value, $id));
    }
}
