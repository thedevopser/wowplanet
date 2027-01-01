<?php

declare(strict_types=1);

namespace App\Domain\Services;

use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\ClientVersion;
use App\Domain\ValueObjects\EvidenceMethod;
use App\Domain\ValueObjects\ExpansionId;

/**
 * Settles between Draenor and Legion, which no Classic client covers, by the expansion a client
 * writes next to an item or a category. Any other answer contradicts the archives and is dropped.
 * A category that names no expansion contradicts nothing, and is told apart.
 */
final readonly class DeclaredExpansions implements ArchivedElementLookup
{
    /**
     * @param  array<int, ExpansionId>  $expansions
     * @param  array<int, int>  $silentCategories  By achievement, the categories that name no expansion
     */
    private function __construct(
        private ClientVersion $clientVersion,
        private EvidenceMethod $evidenceMethod,
        private array $expansions,
        private array $silentCategories = [],
    ) {}

    /**
     * The oldest item speaks for the appearance. Blizzard writes -3 on some items: it is no
     * expansion, and must not pass for the oldest one.
     *
     * @param  array<int, list<int>>  $itemsByAppearance
     * @param  array<int, int>  $expansionByItem
     */
    public static function ofItems(ClientVersion $clientVersion, array $itemsByAppearance, array $expansionByItem): self
    {
        $known = array_filter($expansionByItem, ExpansionId::isReleased(...));
        $expansions = [];

        foreach ($itemsByAppearance as $appearance => $items) {
            $declared = array_intersect_key($known, array_flip($items));

            if ($declared !== []) {
                $expansions[$appearance] = new ExpansionId(min($declared));
            }
        }

        return new self($clientVersion, EvidenceMethod::ItemExpansion, $expansions);
    }

    /**
     * @param  array<int, int>  $categoryByAchievement
     * @param  array<int, int>  $expansionByCategory
     */
    public static function ofCategories(ClientVersion $clientVersion, array $categoryByAchievement, array $expansionByCategory): self
    {
        $dated = array_filter($categoryByAchievement, static fn (int $category): bool => isset($expansionByCategory[$category]));

        return new self($clientVersion, EvidenceMethod::Category, array_map(
            static fn (int $category): ExpansionId => new ExpansionId($expansionByCategory[$category]),
            $dated,
        ), array_diff_key($categoryByAchievement, $dated));
    }

    public function evidenceFor(int $identifier): ?BlizzardEvidence
    {
        if (isset($this->silentCategories[$identifier])) {
            return BlizzardEvidence::silentCategory($this->clientVersion);
        }

        $expansion = $this->expansions[$identifier] ?? null;

        return $expansion instanceof ExpansionId && BlizzardEvidence::acceptsDeclared($expansion)
            ? BlizzardEvidence::declared($this->clientVersion, $this->evidenceMethod, $expansion)
            : null;
    }
}
