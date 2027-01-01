<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Domain\ValueObjects\ClassifiedType;
use App\Domain\ValueObjects\EvidenceSource;
use App\Domain\ValueObjects\ExpansionChange;
use App\Domain\ValueObjects\ExpansionId;

/**
 * A number of elements that share their type, both expansions and their source.
 */
final readonly class ReportCount
{
    public function __construct(
        public ClassifiedType $type,
        public ?int $current,
        public int $proposed,
        public EvidenceSource $source,
        public int $elements,
    ) {}

    public function change(): ExpansionChange
    {
        return ExpansionChange::between($this->current, new ExpansionId($this->proposed));
    }
}
