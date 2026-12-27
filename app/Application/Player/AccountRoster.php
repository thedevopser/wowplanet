<?php

declare(strict_types=1);

namespace App\Application\Player;

/**
 * The characters of the account, as Battle.net listed them at the last login. Ownership is
 * decided on it without calling Blizzard.
 *
 * @phpstan-import-type StoredRosterCharacter from RosterCharacter
 */
final readonly class AccountRoster
{
    /**
     * @param  list<RosterCharacter>  $characters
     */
    public function __construct(private array $characters) {}

    /**
     * @return list<RosterCharacter>
     */
    public function all(): array
    {
        return $this->characters;
    }

    /**
     * @return list<RosterCharacter>
     */
    public function highestLevels(int $limit): array
    {
        $characters = $this->characters;
        usort($characters, static fn (RosterCharacter $a, RosterCharacter $b): int => [$b->level, mb_strtolower($a->name)] <=> [$a->level, mb_strtolower($b->name)]);

        return array_slice($characters, 0, $limit);
    }

    public function isEmpty(): bool
    {
        return $this->characters === [];
    }

    public function owns(string $realmSlug, string $name): bool
    {
        $key = $this->key($realmSlug, $name);

        return array_any($this->characters, fn (RosterCharacter $rosterCharacter): bool => $this->key($rosterCharacter->realmSlug, $rosterCharacter->name) === $key);
    }

    /**
     * @return list<StoredRosterCharacter>
     */
    public function toStored(): array
    {
        return array_map(static fn (RosterCharacter $rosterCharacter): array => $rosterCharacter->toStored(), $this->characters);
    }

    private function key(string $realmSlug, string $name): string
    {
        return mb_strtolower($realmSlug).'/'.mb_strtolower($name);
    }
}
