<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

use InvalidArgumentException;

/**
 * The full version of a game client, such as 4.4.2.60895. Retail and Classic clients number
 * their expansions alike: the major version is one more than the expansion.
 */
final readonly class ClientVersion
{
    public int $major;

    public function __construct(public string $value)
    {
        if (preg_match('/^(\d+)\.\d+\.\d+\.\d+$/D', $this->value, $matches) !== 1) {
            throw new InvalidArgumentException('Invalid client version: '.$this->value);
        }

        $this->major = (int) $matches[1];

        if (! ExpansionId::exists($this->major - 1)) {
            throw new InvalidArgumentException('Client version of no known expansion: '.$this->value);
        }
    }

    public function expansion(): ExpansionId
    {
        return new ExpansionId($this->major - 1);
    }

    public function compareTo(self $other): int
    {
        return version_compare($this->value, $other->value);
    }
}
