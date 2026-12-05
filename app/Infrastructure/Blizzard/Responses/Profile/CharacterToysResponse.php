<?php

declare(strict_types=1);

namespace App\Infrastructure\Blizzard\Responses\Profile;

use App\Infrastructure\Blizzard\Responses\ResponsePayload;

/**
 * The collected toys, `…/collections/toys`. A failed call reaches here as an empty response:
 * the toys are then unknown, not absent.
 */
final readonly class CharacterToysResponse
{
    /**
     * @param  list<int>|null  $toyIds  null when the response said nothing
     */
    public function __construct(public ?array $toyIds) {}

    public static function fromPayload(ResponsePayload $responsePayload): self
    {
        if ($responsePayload->isEmpty()) {
            return new self(null);
        }

        return new self(array_map(
            static fn (ResponsePayload $entry): int => $entry->requiredObject('toy')->requiredInt('id'),
            $responsePayload->objectList('toys'),
        ));
    }
}
