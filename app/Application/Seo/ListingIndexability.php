<?php

declare(strict_types=1);

namespace App\Application\Seo;

/**
 * Below the threshold a database listing has no content of its own: it leaves the
 * index and the sitemap.
 */
final class ListingIndexability
{
    // @pest-mutate-ignore
    public const int MINIMUM_ITEMS = 5;

    public static function isIndexable(int $itemCount): bool
    {
        if ($itemCount < 0) {
            throw new \InvalidArgumentException(sprintf('A listing cannot hold %d items.', $itemCount));
        }

        return $itemCount >= self::MINIMUM_ITEMS;
    }

    public static function robotsFor(int $itemCount): RobotsDirective
    {
        return self::isIndexable($itemCount) ? RobotsDirective::Indexable : RobotsDirective::NoIndex;
    }
}
