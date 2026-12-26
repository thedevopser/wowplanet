<?php

declare(strict_types=1);

namespace App\Application\Player;

/**
 * Where a login link was placed. Set by the link itself, never guessed from the referer.
 */
enum LoginOrigin: string
{
    case Database = 'database';
    case Character = 'character';
    case Account = 'account';
    case Other = 'other';

    public static function fromQuery(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::Other;
    }
}
