<?php

declare(strict_types=1);

namespace App\Application\Player;

use RuntimeException;

final class PlayerNotIdentifiedException extends RuntimeException
{
    public static function inSession(): self
    {
        return new self('No known player is identified in this session.');
    }
}
