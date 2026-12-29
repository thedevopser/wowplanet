<?php

declare(strict_types=1);

namespace App\Domain\Services;

use App\Domain\Exceptions\IncompleteClientHistoryException;
use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\ClientContents;

/**
 * Dates identifiers by the first client that holds them. The archives of the Retail client
 * start with 7.3.5, which says nothing of what came before: those identifiers are looked up
 * in the Classic clients, each frozen on its own expansion.
 */
final readonly class ClientDating
{
    // @pest-mutate-ignore
    private const int FIRST_ARCHIVED_MAJOR = 7;

    // @pest-mutate-ignore
    private const int FIRST_CLASSIC_MAJOR = 1;

    /** @var list<ClientContents> */
    private array $retail;

    /** @var list<ClientContents> */
    private array $classic;

    /**
     * @param  list<ClientContents>  $retail
     * @param  list<ClientContents>  $classic
     */
    public function __construct(array $retail, array $classic)
    {
        $this->retail = $this->oldestFirst($retail);
        $this->classic = $this->oldestFirst($classic);

        $this->assertEveryExpansion('Retail', $this->retail, self::FIRST_ARCHIVED_MAJOR);
        $this->assertEveryExpansion('Classic', $this->classic, self::FIRST_CLASSIC_MAJOR);
    }

    /**
     * @return array<int, BlizzardEvidence>
     */
    public function evidence(): array
    {
        $evidence = [];

        foreach ($this->retail as $clientContents) {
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
            $dates[$identifier] = $this->dateFrom($clientContents, $identifier);
        }

        return $dates;
    }

    private function dateFrom(ClientContents $firstRetail, int $identifier): BlizzardEvidence
    {
        if ($firstRetail->version->major > self::FIRST_ARCHIVED_MAJOR) {
            return BlizzardEvidence::firstClient($firstRetail->version);
        }

        $firstClassic = array_find(
            $this->classic,
            static fn (ClientContents $clientContents): bool => $clientContents->holds($identifier),
        );

        return $firstClassic instanceof ClientContents
            ? BlizzardEvidence::firstClient($firstClassic->version)
            : BlizzardEvidence::undecided($firstRetail->version);
    }

    /**
     * @param  list<ClientContents>  $clients
     * @return list<ClientContents>
     */
    private function oldestFirst(array $clients): array
    {
        usort($clients, static fn (ClientContents $first, ClientContents $second): int => $first->version->compareTo($second->version));

        return $clients;
    }

    /**
     * @param  list<ClientContents>  $clients
     */
    private function assertEveryExpansion(string $family, array $clients, int $firstMajor): void
    {
        $majors = array_map(static fn (ClientContents $clientContents): int => $clientContents->version->major, $clients);

        $missing = array_diff(range($firstMajor, max([$firstMajor, ...$majors])), $majors);

        if ($missing !== []) {
            throw IncompleteClientHistoryException::missing($family, min($missing));
        }
    }
}
