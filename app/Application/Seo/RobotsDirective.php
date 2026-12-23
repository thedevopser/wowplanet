<?php

declare(strict_types=1);

namespace App\Application\Seo;

/**
 * Content of the robots meta a page declares through `meta.robots`; a page that
 * declares nothing is indexable.
 */
enum RobotsDirective: string
{
    case Indexable = 'max-image-preview:large';
    case NoIndex = 'noindex';
}
