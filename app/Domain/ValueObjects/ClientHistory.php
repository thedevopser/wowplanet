<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

use App\Domain\Exceptions\IncompleteClientHistoryException;

/**
 * The clients of a family from the oldest to the latest, without a missing expansion.
 */
final readonly class ClientHistory
{
    /**
     * @param  list<ClientContents>  $clients
     */
    private function __construct(public array $clients) {}

    /**
     * The archives of the Retail client start with the last version of Legion.
     *
     * @param  list<ClientContents>  $clients
     */
    public static function retail(array $clients): self
    {
        return self::since(new ExpansionId(ExpansionId::LEGION), 'Retail', $clients);
    }

    /**
     * @param  list<ClientContents>  $clients
     */
    public static function classic(array $clients, ExpansionId $since = new ExpansionId(ExpansionId::CLASSIC)): self
    {
        return self::since($since, 'Classic', $clients);
    }

    /**
     * @param  list<int>  $identifiers
     */
    public function firstHolding(array $identifiers): ?ClientVersion
    {
        return array_find(
            $this->clients,
            static fn (ClientContents $clientContents): bool => array_any($identifiers, $clientContents->holds(...)),
        )?->version;
    }

    /**
     * @param  list<ClientContents>  $clients
     */
    private static function since(ExpansionId $first, string $family, array $clients): self
    {
        $kept = array_filter(
            $clients,
            static fn (ClientContents $clientContents): bool => $clientContents->version->expansion()->value >= $first->value,
        );

        usort($kept, static fn (ClientContents $one, ClientContents $other): int => $one->version->compareTo($other->version));

        self::assertEveryExpansion($family, $kept, $first);

        return new self($kept);
    }

    /**
     * @param  list<ClientContents>  $clients
     */
    private static function assertEveryExpansion(string $family, array $clients, ExpansionId $first): void
    {
        $expansions = array_map(static fn (ClientContents $clientContents): int => $clientContents->version->expansion()->value, $clients);
        $missing = array_diff(range($first->value, max([$first->value, ...$expansions])), $expansions);

        if ($missing !== []) {
            throw IncompleteClientHistoryException::missing($family, min($missing) + 1);
        }
    }
}
