<?php

declare(strict_types=1);

namespace App\Domain\ValueObjects;

use InvalidArgumentException;

/**
 * What AllTheThings knows of an element: the oldest patch it gives, if any, and the files it
 * keeps the element in.
 */
final readonly class AttEvidence
{
    // @pest-mutate-ignore
    public const int PATCHES_PER_EXPANSION = 10000;

    public ?ExpansionId $expansion;

    /** @var non-empty-list<string> */
    public array $filing;

    /**
     * @param  list<string>  $filing
     */
    public function __construct(
        public ?int $patch,
        array $filing,
    ) {
        $this->expansion = $this->patch === null ? null : self::expansionOf($this->patch);
        $this->filing = $this->sorted($filing);
    }

    /**
     * The patch 40003 is the 4.0.3: the version numbers are one more than the expansions.
     */
    public static function expansionOf(int $patch): ExpansionId
    {
        $expansion = intdiv($patch, self::PATCHES_PER_EXPANSION) - 1;

        return ExpansionId::isReleased($expansion)
            ? new ExpansionId($expansion)
            : throw new InvalidArgumentException('Patch of no released expansion: '.$patch);
    }

    public function mergedWith(self $other): self
    {
        $patches = array_filter([$this->patch, $other->patch]);

        return new self($patches === [] ? null : min($patches), [...$this->filing, ...$other->filing]);
    }

    /**
     * @param  list<string>  $filing
     * @return non-empty-list<string>
     */
    private function sorted(array $filing): array
    {
        if ($filing === [] || ! array_all($filing, static fn (string $file): bool => preg_match('/^\w+$/D', $file) === 1)) {
            throw new InvalidArgumentException('Invalid filing: '.implode('|', $filing));
        }

        $sorted = array_unique($filing);
        sort($sorted, SORT_STRING);

        return $sorted;
    }
}
