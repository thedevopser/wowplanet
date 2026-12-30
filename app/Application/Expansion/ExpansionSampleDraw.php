<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Domain\ValueObjects\ExpansionId;
use Random\Randomizer;

/**
 * Draws the elements the maintainer checks by hand, while the catalogue is read: ten of each
 * type, among those the report classifies. It never holds more than the elements drawn so far,
 * and each one offered has the same chance to stay.
 */
final class ExpansionSampleDraw
{
    // @pest-mutate-ignore
    private const int ELEMENTS_PER_TYPE = 10;

    /** @var array<string, array<int, ClassifiedElement>> */
    private array $drawn = [];

    /** @var array<string, int> */
    private array $offered = [];

    public function __construct(private readonly Randomizer $randomizer) {}

    public function offer(ClassifiedElement $classifiedElement): void
    {
        if ($classifiedElement->verdict->expansion->value === ExpansionId::UNCLASSIFIED) {
            return;
        }

        $type = $classifiedElement->element->type->value;
        $offered = $this->offered[$type] ?? 0;
        $this->offered[$type] = $offered + 1;
        $place = $offered < self::ELEMENTS_PER_TYPE ? $offered : $this->randomizer->getInt(0, $offered);

        if ($place < self::ELEMENTS_PER_TYPE) {
            $this->drawn[$type][$place] = $classifiedElement;
        }
    }

    /**
     * @return list<ClassifiedElement>
     */
    public function elements(): array
    {
        return array_merge(...array_values($this->drawn));
    }
}
