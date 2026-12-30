<?php

declare(strict_types=1);

namespace App\Domain\Services;

use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\ClientContents;
use App\Domain\ValueObjects\ClientHistory;
use App\Domain\ValueObjects\ClientVersion;
use App\Domain\ValueObjects\ExpansionId;

/**
 * Dates identifiers by the first Retail client that holds them. The archives of that client
 * start with 7.3.5, which says nothing of what came before: those identifiers go through the
 * lookups, in their order, and stay undecided when none of them answers.
 */
final readonly class ClientDating
{
    /** @var list<ArchivedElementLookup> */
    private array $lookups;

    public function __construct(
        private ClientHistory $clientHistory,
        ArchivedElementLookup ...$lookups,
    ) {
        $this->lookups = array_values($lookups);
    }

    /**
     * @return array<int, BlizzardEvidence>
     */
    public function evidence(): array
    {
        $evidence = [];

        foreach ($this->clientHistory->clients as $clientContents) {
            $evidence += $this->datesOf($clientContents, array_diff_key($clientContents->identifiers, $evidence));
        }

        return $evidence;
    }

    /**
     * @param  array<int, true>  $newIdentifiers
     * @return array<int, BlizzardEvidence>
     */
    private function datesOf(ClientContents $clientContents, array $newIdentifiers): array
    {
        $dates = [];

        foreach (array_keys($newIdentifiers) as $identifier) {
            $dates[$identifier] = $this->dateFrom($clientContents->version, $identifier);
        }

        return $dates;
    }

    private function dateFrom(ClientVersion $firstRetail, int $identifier): BlizzardEvidence
    {
        if ($firstRetail->expansion()->value > ExpansionId::LEGION) {
            return BlizzardEvidence::firstClient($firstRetail);
        }

        foreach ($this->lookups as $lookup) {
            $evidence = $lookup->evidenceFor($identifier);

            if ($evidence instanceof BlizzardEvidence) {
                return $evidence;
            }
        }

        return BlizzardEvidence::undecided($firstRetail);
    }
}
