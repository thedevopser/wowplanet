<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

use InvalidArgumentException;

/**
 * What the clients of Blizzard say of an element, and which client says it. An undecided
 * element was already there in the first archives and nothing tells Draenor from Legion.
 */
final readonly class BlizzardEvidence
{
    private function __construct(
        public EvidenceMethod $method,
        public ClientVersion $version,
        public ?ExpansionId $expansion,
    ) {}

    public static function firstClient(ClientVersion $clientVersion, EvidenceMethod $evidenceMethod = EvidenceMethod::Client): self
    {
        if (! $evidenceMethod->isPresence()) {
            throw new InvalidArgumentException('Not a presence in a client: '.$evidenceMethod->value);
        }

        return new self($evidenceMethod, $clientVersion, $clientVersion->expansion());
    }

    /**
     * What a client declares is only trusted where no Classic client exists to settle it.
     */
    public static function declared(ClientVersion $clientVersion, EvidenceMethod $evidenceMethod, ExpansionId $expansionId): self
    {
        if (! $evidenceMethod->isDeclaration()) {
            throw new InvalidArgumentException('Not a declared expansion: '.$evidenceMethod->value);
        }

        if (! self::acceptsDeclared($expansionId)) {
            throw new InvalidArgumentException('Neither Draenor nor Legion: '.$expansionId->value);
        }

        return new self($evidenceMethod, $clientVersion, $expansionId);
    }

    public static function acceptsDeclared(ExpansionId $expansionId): bool
    {
        return in_array($expansionId->value, [ExpansionId::WARLORDS_OF_DRAENOR, ExpansionId::LEGION], true);
    }

    public static function undecided(ClientVersion $clientVersion): self
    {
        return new self(EvidenceMethod::Undecided, $clientVersion, null);
    }

    /**
     * Undecided as well, by an achievement whose category names no expansion in the given client.
     */
    public static function silentCategory(ClientVersion $clientVersion): self
    {
        return new self(EvidenceMethod::SilentCategory, $clientVersion, null);
    }
}
