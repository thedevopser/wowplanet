<?php

declare(strict_types=1);

namespace App\Infrastructure\Blizzard\Responses\Profile;

use App\Infrastructure\Blizzard\Responses\ResponsePayload;

/**
 * The earned titles, `…/titles`. A failed call reaches here as an empty response: the titles
 * are then unknown, not absent.
 */
final readonly class CharacterTitlesResponse
{
    /**
     * @param  list<int>|null  $titleIds  null when the response said nothing
     */
    public function __construct(public ?array $titleIds) {}

    public static function fromPayload(ResponsePayload $responsePayload): self
    {
        if ($responsePayload->isEmpty()) {
            return new self(null);
        }

        return new self(array_map(
            static fn (ResponsePayload $entry): int => $entry->requiredInt('id'),
            $responsePayload->objectList('titles'),
        ));
    }
}
