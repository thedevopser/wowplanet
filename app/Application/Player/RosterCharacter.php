<?php

declare(strict_types=1);

namespace App\Application\Player;

/**
 * A character of the account as stored on the player. Class, race and faction labels
 * depend on the language and are resolved when shown.
 *
 * @phpstan-type StoredRosterCharacter array{id: int, name: string, realm: string, realmSlug: string, level: int, classId: int, raceId: int, faction: string}
 */
final readonly class RosterCharacter
{
    public function __construct(
        public int $id,
        public string $name,
        public string $realm,
        public string $realmSlug,
        public int $level,
        public int $classId,
        public int $raceId,
        public string $faction,
    ) {}

    /**
     * @return StoredRosterCharacter
     */
    public function toStored(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'realm' => $this->realm,
            'realmSlug' => $this->realmSlug,
            'level' => $this->level,
            'classId' => $this->classId,
            'raceId' => $this->raceId,
            'faction' => $this->faction,
        ];
    }
}
