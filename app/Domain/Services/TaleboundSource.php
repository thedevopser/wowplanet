<?php

declare(strict_types=1);

namespace App\Domain\Services;

/**
 * Talebound rewards are only recognisable by the in-game source text of the client, read in
 * English: "Talebound", "Vendor: Talebound" or "Game Mode: |rTalebound". Neither the API nor
 * any other DB2 column marks them. The name must stand as a whole word, which a UI escape
 * code glued to it ("|r", "|cAARRGGBB") does not prevent.
 */
final class TaleboundSource
{
    private const string GAME_MODE = '/(?:\|r|\|c[0-9A-Fa-f]{8}|(?<![A-Za-z]))Talebound(?![A-Za-z])/';

    public function matches(string $sourceText): bool
    {
        return preg_match(self::GAME_MODE, $sourceText) === 1;
    }
}
