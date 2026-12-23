<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

/**
 * The catalogue sections whose sub-pages are cut by an imported category or slot.
 */
enum CatalogCollection: string
{
    case Mounts = 'mounts';
    case Pets = 'pets';
    case Decors = 'decors';
    case Appearances = 'appearances';
}
