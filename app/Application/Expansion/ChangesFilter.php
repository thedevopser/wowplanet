<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Domain\ValueObjects\ClassifiedType;

/**
 * The filters of the list, as the address spells them. A value the page does not offer is
 * ignored rather than refused: an old link still opens the list.
 */
final readonly class ChangesFilter
{
    // @pest-mutate-ignore
    public const string WITHOUT_EXPANSION = 'none';

    private function __construct(
        public ?ClassifiedType $type,
        public ListedNature $nature,
        public ?string $from,
        public ?string $to,
    ) {}

    /**
     * @param  list<string>  $fromValues
     * @param  list<string>  $toValues
     */
    public static function among(array $fromValues, array $toValues, ?string $type, ?string $nature, ?string $from, ?string $to): self
    {
        $listedNature = ListedNature::tryFrom((string) $nature) ?? ListedNature::Moved;

        return new self(
            $listedNature === ListedNature::OffTier ? ClassifiedType::Recipe : ClassifiedType::tryFrom((string) $type),
            $listedNature,
            in_array($from, $fromValues, true) ? $from : null,
            in_array($to, $toValues, true) ? $to : null,
        );
    }
}
