<?php

declare(strict_types=1);

use App\Infrastructure\Blizzard\Responses\Profile\CharacterTitlesResponse;
use App\Infrastructure\Blizzard\Responses\Profile\CharacterToysResponse;
use App\Infrastructure\Blizzard\Responses\ResponsePayload;

/**
 * @param  array<string, mixed>  $decoded
 */
function profilePayload(string $path, array $decoded): ResponsePayload
{
    return ResponsePayload::forEndpoint('profile/wow/character/dalaran/gothdroid/'.$path, $decoded);
}

test('collected toys are read from their toy reference', function (): void {
    expect(CharacterToysResponse::fromPayload(profilePayload('collections/toys', ['toys' => [['toy' => ['id' => 378, 'name' => 'Piccolo']], ['toy' => ['id' => 1793]]]]))->toyIds)
        ->toBe([378, 1793]);
});

test('earned titles are read from the title list, not from the active title', function (): void {
    expect(CharacterTitlesResponse::fromPayload(profilePayload('titles', [
        'active_title' => ['id' => 801, 'name' => 'illustre pourfendeur'],
        'titles' => [['id' => 42, 'name' => 'Chercheur'], ['id' => 813, 'name' => 'l’oreille attentive']],
    ]))->titleIds)->toBe([42, 813]);
});

test('a character without any toy or title has empty lists', function (): void {
    expect(CharacterToysResponse::fromPayload(profilePayload('collections/toys', ['toys' => []]))->toyIds)->toBe([])
        ->and(CharacterTitlesResponse::fromPayload(profilePayload('titles', ['titles' => []]))->titleIds)->toBe([]);
});

test('an empty response, the mark of a failed or refused call, knows nothing of the toys or titles', function (): void {
    expect(CharacterToysResponse::fromPayload(profilePayload('collections/toys', []))->toyIds)->toBeNull()
        ->and(CharacterTitlesResponse::fromPayload(profilePayload('titles', []))->titleIds)->toBeNull();
});
