<?php

declare(strict_types=1);

namespace App\Application\Player;

/**
 * The single rule of who opens a character sheet, for its page and its endpoints alike: the
 * player whose stored characters hold it, decided without calling Blizzard.
 */
final readonly class CharacterSheetGate
{
    public function __construct(private CurrentPlayer $currentPlayer) {}

    public function accessTo(string $realmSlug, string $name): SheetAccess
    {
        if (! $this->currentPlayer->isIdentified()) {
            return SheetAccess::Anonymous;
        }

        return $this->currentPlayer->roster()->owns($realmSlug, $name) ? SheetAccess::Granted : SheetAccess::Refused;
    }
}
