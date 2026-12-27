<?php

declare(strict_types=1);

namespace App\Application\Player;

/**
 * What the cookie of a remembered device holds: a selector that finds its line, and a
 * secret validator of which the database only keeps the hash.
 */
final readonly class RememberedCredential
{
    private const string COOKIE_PATTERN = '/\A([0-9a-f]{24}):([0-9a-f]{64})\z/';

    private const string HASH_ALGORITHM = 'sha256';

    private const int SELECTOR_BYTES = 12; // @pest-mutate-ignore

    private const int VALIDATOR_BYTES = 32; // @pest-mutate-ignore

    private function __construct(
        public string $selector,
        #[\SensitiveParameter] private string $validator,
    ) {}

    public static function generate(): self
    {
        return new self(bin2hex(random_bytes(self::SELECTOR_BYTES)), bin2hex(random_bytes(self::VALIDATOR_BYTES)));
    }

    public static function tryFromCookie(#[\SensitiveParameter] string $cookie): ?self
    {
        if (preg_match(self::COOKIE_PATTERN, $cookie, $parts) !== 1) {
            return null;
        }

        return new self($parts[1], $parts[2]);
    }

    public function toCookie(): string
    {
        return $this->selector.':'.$this->validator;
    }

    public function validatorHash(): string
    {
        return hash(self::HASH_ALGORITHM, $this->validator);
    }

    public function matches(string $validatorHash): bool
    {
        return hash_equals($validatorHash, $this->validatorHash());
    }
}
