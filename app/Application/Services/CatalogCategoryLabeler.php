<?php

declare(strict_types=1);

namespace App\Application\Services;

use App\Domain\Exceptions\UnknownCatalogCategoryException;
use App\Domain\Services\CatalogCategoryLabels;
use App\Domain\ValueObjects\CatalogCollection;
use Psr\Log\LoggerInterface;

/**
 * Names an imported category in the language of the page. A category the taxonomy gained
 * after the last delivery gets a generic label rather than its raw identifier, and is logged
 * so that it gets a label of its own.
 */
final readonly class CatalogCategoryLabeler
{
    private const string UNKNOWN_CATEGORY_KEY = 'seo.database.categories.unknown';

    public function __construct(
        private CatalogCategoryLabels $catalogCategoryLabels,
        private LoggerInterface $logger,
    ) {}

    public function label(CatalogCollection $catalogCollection, string $category): string
    {
        try {
            return __($this->catalogCategoryLabels->keyFor($catalogCollection, $category));
        } catch (UnknownCatalogCategoryException) {
            $this->logger->warning('Catalog category without a label', [
                'collection' => $catalogCollection->value,
                'category' => $category,
            ]);

            return __(self::UNKNOWN_CATEGORY_KEY);
        }
    }
}
