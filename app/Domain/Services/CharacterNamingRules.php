<?php

declare(strict_types=1);

namespace App\Domain\Services;

use App\Domain\Exceptions\ImplausibleCharacterException;

/**
 * The game allows 2 to 12 letters per character name, any alphabet; realm slugs are ASCII.
 * Checking them first spares a Blizzard call on a lookup that can only answer 404.
 */
final class CharacterNamingRules
{
    private const string NAME_PATTERN = '/^\p{L}{2,12}$/u';

    private const string REALM_PATTERN = '/^[a-z0-9-]+$/i';

    public function assertPlausible(string $realm, string $name): void
    {
        if (preg_match(self::REALM_PATTERN, $realm) !== 1) {
            throw ImplausibleCharacterException::realm($realm);
        }

        if (preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw ImplausibleCharacterException::name($name);
        }
    }
}
