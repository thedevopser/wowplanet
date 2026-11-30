<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use InvalidArgumentException;

class ImplausibleCharacterException extends InvalidArgumentException
{
    public static function name(string $name): self
    {
        return new self(sprintf('Character name [%s] cannot exist.', $name));
    }

    public static function realm(string $realm): self
    {
        return new self(sprintf('Realm slug [%s] cannot exist.', $realm));
    }
}
