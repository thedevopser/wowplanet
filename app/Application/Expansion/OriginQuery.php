<?php

declare(strict_types=1);

namespace App\Application\Expansion;

use App\Domain\ValueObjects\ClassifiedType;

/**
 * What the administrator looks for, as the address spells it. An unknown type stands for every
 * type, and a page below the first one for the first one.
 */
final readonly class OriginQuery
{
    private const int FIRST_PAGE = 1;

    private function __construct(
        public string $search,
        public ?ClassifiedType $type,
        public int $page,
    ) {}

    public static function fromAddress(?string $search, ?string $type, ?string $page): self
    {
        $searchedType = ClassifiedType::tryFrom($type ?? '');

        return new self(
            mb_trim($search ?? ''),
            in_array($searchedType, OriginSearch::TYPES, true) ? $searchedType : null,
            max(self::FIRST_PAGE, (int) $page),
        );
    }

    /**
     * @return list<ClassifiedType>
     */
    public function types(): array
    {
        return $this->type instanceof ClassifiedType ? [$this->type] : OriginSearch::TYPES;
    }

    /**
     * @return array{search: string, type: string|null, page: int}
     */
    public function toArray(): array
    {
        return ['search' => $this->search, 'type' => $this->type?->value, 'page' => $this->page];
    }
}
