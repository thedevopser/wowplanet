<?php

declare(strict_types=1);

namespace App\Application\Seo;

/**
 * What a database listing holds of its collection: the whole section, or the part one
 * expansion, category, wardrobe slot or profession cuts out of it.
 */
enum ListingScope: string
{
    case Section = 'section';
    case Expansion = 'expansion';
    case Category = 'category';
    case Slot = 'slot';
    case Profession = 'profession';
}
