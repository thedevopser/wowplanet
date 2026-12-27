<?php

declare(strict_types=1);

namespace App\Application\Player;

/**
 * A refresh goes back through Battle.net without being a new login won by the page.
 */
enum LoginTrigger: string
{
    case Login = 'login';
    case Refresh = 'refresh';

    public static function fromQuery(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::Login;
    }
}
