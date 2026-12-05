<?php

declare(strict_types=1);

namespace App\Infrastructure\Blizzard\Responses;

/**
 * A detail of `data/wow/title/{id}`, reduced to the achievements that give the title. It is
 * the only place where the API links a title to an achievement: the achievement detail only
 * names its title in a free text.
 */
final readonly class TitleDocument
{
    /**
     * @param  list<int>  $achievementIds
     */
    public function __construct(
        public int $id,
        public array $achievementIds,
    ) {}

    public static function fromPayload(ResponsePayload $responsePayload): self
    {
        $achievements = $responsePayload->optionalObject('source')?->objectList('achievements') ?? [];

        return new self(
            id: $responsePayload->requiredInt('id'),
            achievementIds: array_map(
                static fn (ResponsePayload $achievement): int => $achievement->requiredInt('id'),
                $achievements,
            ),
        );
    }
}
