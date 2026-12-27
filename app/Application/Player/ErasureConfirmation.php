<?php

declare(strict_types=1);

namespace App\Application\Player;

/**
 * What a player types to confirm the deletion of their data: their BattleTag or, when the
 * site does not know it, the word the page asks for.
 */
final readonly class ErasureConfirmation
{
    private function __construct(private string $expected) {}

    public static function for(?string $battleTag, string $fallbackWord): self
    {
        $expected = self::normalized($battleTag ?? '');

        return new self($expected === '' ? self::normalized($fallbackWord) : $expected);
    }

    public function matches(string $typed): bool
    {
        return self::normalized($typed) === $this->expected;
    }

    private static function normalized(string $value): string
    {
        return mb_strtolower(mb_trim($value));
    }
}
