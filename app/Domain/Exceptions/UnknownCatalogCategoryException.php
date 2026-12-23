<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use App\Domain\ValueObjects\CatalogCollection;
use InvalidArgumentException;

class UnknownCatalogCategoryException extends InvalidArgumentException
{
    public static function in(CatalogCollection $catalogCollection, string $category): self
    {
        return new self(sprintf('The %s category "%s" has no label.', $catalogCollection->value, $category));
    }
}
