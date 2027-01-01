<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

/**
 * What justifies the expansion of an element, as its line keeps it. A recipe takes its expansion
 * from its tier: the method, the version and the patch then tell its arrival in the game.
 *
 * @phpstan-type OriginColumns array{origin_source: string, origin_method: string|null, origin_version: string|null, origin_patch: int|null, origin_tier_id: int|null, origin_arrival: int|null}
 */
final readonly class ElementOrigin
{
    public const string OLDEST_PATCH = 'oldest_patch';

    private function __construct(
        public EvidenceSource $source,
        private ?string $method = null,
        private ?string $version = null,
        private ?int $patch = null,
        private ?int $tierId = null,
        public ?ExpansionId $arrival = null,
    ) {}

    public static function unproved(): self
    {
        return new self(EvidenceSource::None);
    }

    public static function client(EvidenceSource $evidenceSource, BlizzardEvidence $blizzardEvidence): self
    {
        return new self($evidenceSource, $blizzardEvidence->method->value, $blizzardEvidence->version->value);
    }

    public static function att(AttEvidence $attEvidence): self
    {
        return new self(EvidenceSource::Att, self::OLDEST_PATCH, patch: $attEvidence->patch);
    }

    /**
     * The same evidence, read as the arrival of a recipe.
     */
    public function ofRecipe(EvidenceSource $evidenceSource, ?RecipeTier $recipeTier, ?ExpansionId $arrival): self
    {
        return new self($evidenceSource, $this->method, $this->version, $this->patch, $recipeTier?->id, $arrival);
    }

    /**
     * @return OriginColumns
     */
    public function columns(): array
    {
        return [
            'origin_source' => $this->source->value,
            'origin_method' => $this->method,
            'origin_version' => $this->version,
            'origin_patch' => $this->patch,
            'origin_tier_id' => $this->tierId,
            'origin_arrival' => $this->arrival?->value,
        ];
    }
}
