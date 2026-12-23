<?php

declare(strict_types=1);

namespace App\Application\Seo;

use InvalidArgumentException;

/**
 * What a listing introduction says, already counted: the collection, the part of it the page
 * lists, how many items it holds and how many of them each curated source brings.
 */
final readonly class ListingFacts
{
    /**
     * @param  array<string, int>  $itemCountsBySource
     */
    private function __construct(
        public ListingCollection $collection,
        public ListingScope $scope,
        public ?string $scopeLabel,
        public int $itemCount,
        public array $itemCountsBySource,
    ) {
        if ($itemCount < 0) {
            throw new InvalidArgumentException(sprintf('A listing cannot hold %d items.', $itemCount));
        }
    }

    /**
     * @param  array<string, int>  $itemCountsBySource
     */
    public static function section(ListingCollection $listingCollection, int $itemCount, array $itemCountsBySource = []): self
    {
        return new self($listingCollection, ListingScope::Section, null, $itemCount, $itemCountsBySource);
    }

    /**
     * @param  array<string, int>  $itemCountsBySource
     */
    public static function scoped(ListingCollection $listingCollection, ListingScope $listingScope, string $scopeLabel, int $itemCount, array $itemCountsBySource = []): self
    {
        if (! in_array($listingScope, $listingCollection->scopes(), true)) {
            throw new InvalidArgumentException(sprintf('The %s are not listed by %s.', $listingCollection->value, $listingScope->value));
        }

        throw_if(trim($scopeLabel) === '', InvalidArgumentException::class, 'A scoped listing needs a label for its scope.');

        return new self($listingCollection, $listingScope, $scopeLabel, $itemCount, $itemCountsBySource);
    }
}
