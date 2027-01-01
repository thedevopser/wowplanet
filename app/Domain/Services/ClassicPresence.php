<?php

declare(strict_types=1);

namespace App\Domain\Services;

use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\ClientHistory;
use App\Domain\ValueObjects\ClientVersion;
use App\Domain\ValueObjects\EvidenceMethod;

/**
 * Dates an element by the first Classic client that holds it, each being frozen on its own
 * expansion. The Classic clients number the mounts, the pets, the recipes and the appearances
 * their own way: those are looked up by their spell or by their items.
 */
final readonly class ClassicPresence implements ArchivedElementLookup
{
    /**
     * @param  array<int, list<int>>|null  $traces  What to look for, by element; null for the element itself
     */
    private function __construct(
        private ClientHistory $clientHistory,
        private EvidenceMethod $evidenceMethod,
        private ?array $traces,
    ) {}

    public static function ofIdentifier(ClientHistory $clientHistory): self
    {
        return new self($clientHistory, EvidenceMethod::Client, null);
    }

    /**
     * @param  array<int, int>  $spells  Spell by element, zero for an element that has none
     */
    public static function ofSpell(ClientHistory $clientHistory, array $spells): self
    {
        return new self($clientHistory, EvidenceMethod::Spell, array_map(
            static fn (int $spell): array => [$spell],
            array_filter($spells),
        ));
    }

    /**
     * @param  array<int, list<int>>  $items  Items by element
     */
    public static function ofItems(ClientHistory $clientHistory, array $items): self
    {
        return new self($clientHistory, EvidenceMethod::Item, $items);
    }

    public function evidenceFor(int $identifier): ?BlizzardEvidence
    {
        $first = $this->clientHistory->firstHolding($this->tracesOf($identifier));

        return $first instanceof ClientVersion ? BlizzardEvidence::firstClient($first, $this->evidenceMethod) : null;
    }

    /**
     * @return list<int>
     */
    private function tracesOf(int $identifier): array
    {
        return $this->traces === null ? [$identifier] : $this->traces[$identifier] ?? [];
    }
}
