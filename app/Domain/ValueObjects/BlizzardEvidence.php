<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

/**
 * What the clients of Blizzard say of an element, and which client says it. An undecided
 * element was already there in the first archives and no Classic client holds it.
 */
final readonly class BlizzardEvidence
{
    private function __construct(
        public EvidenceMethod $method,
        public ClientVersion $version,
        public ?ExpansionId $expansion,
    ) {}

    public static function firstClient(ClientVersion $clientVersion): self
    {
        return new self(EvidenceMethod::Client, $clientVersion, $clientVersion->expansion());
    }

    public static function undecided(ClientVersion $clientVersion): self
    {
        return new self(EvidenceMethod::Undecided, $clientVersion, null);
    }
}
