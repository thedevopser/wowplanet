<?php

declare(strict_types=1);

namespace App\Infrastructure\Blizzard\Responses;

/**
 * A detail of `data/wow/toy/{id}`, reduced to the item a toy is and its name. A toy has no
 * name of its own: the API names it after its item, in the locale asked.
 */
final readonly class ToyDocument
{
    public function __construct(
        public int $id,
        public int $itemId,
        public ?string $name,
    ) {}

    public static function fromPayload(ResponsePayload $responsePayload): self
    {
        $item = $responsePayload->requiredObject('item');

        return new self(
            id: $responsePayload->requiredInt('id'),
            itemId: $item->requiredInt('id'),
            name: TrimmedText::firstNonEmpty($item->optionalString('name')),
        );
    }
}
