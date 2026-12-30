<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Domain\ValueObjects\ClassifiedType;

/**
 * An active element of the catalogue, whatever its type. The mounts and the pets carry no
 * expansion at all.
 */
final readonly class CatalogueElement
{
    public function __construct(
        public ClassifiedType $type,
        public int $id,
        public string $name,
        public ?int $expansion,
    ) {}
}
