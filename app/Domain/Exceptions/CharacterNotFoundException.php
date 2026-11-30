<?php

declare(strict_types=1);

namespace App\Domain\Exceptions;

use RuntimeException;

class CharacterNotFoundException extends RuntimeException
{
    public static function on(string $realm, string $name): self
    {
        return new self(sprintf('Character [%s] does not exist on realm [%s].', $name, $realm));
    }
}
