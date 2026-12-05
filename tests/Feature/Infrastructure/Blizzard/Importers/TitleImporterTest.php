<?php

declare(strict_types=1);

use App\Infrastructure\Blizzard\BlizzardApiClient;
use App\Infrastructure\Blizzard\Importers\TitleImporter;
use App\Models\WowTitle;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Sleep;
use Mockery\MockInterface;

beforeEach(function (): void {
    Sleep::fake();

    /** @var BlizzardApiClient&MockInterface $client */
    $client = $this->mock(BlizzardApiClient::class);
    $this->client = $client;
});

/**
 * @param  list<array{id: int, name: string}>|null  $french  null for an index that does not answer
 * @param  list<array{id: int, name: string}>  $english
 */
function answerTitleIndex(MockInterface $client, ?array $french, array $english = []): void
{
    $client->shouldReceive('get')
        ->withArgs(fn (string $endpoint, array $query): bool => $endpoint === 'data/wow/title/index' && ! isset($query['locale']))
        ->andReturnUsing(fn (): array => $french === null ? throw new RuntimeException('HTTP 503') : ['titles' => $french]);
    $client->shouldReceive('get')
        ->withArgs(fn (string $endpoint, array $query): bool => $endpoint === 'data/wow/title/index' && ($query['locale'] ?? null) === 'en_US')
        ->andReturn(['titles' => $english]);
}

/**
 * @param  list<int>|null  $achievementIds  null for a detail that fails
 */
function answerTitleDetail(MockInterface $client, int $titleId, ?array $achievementIds): void
{
    $body = $achievementIds === null ? null : [
        'id' => $titleId,
        'name' => 'Titre '.$titleId,
        'source' => [
            'type' => ['type' => 'ACHIEVEMENT'],
            'achievements' => array_map(static fn (int $id): array => ['id' => $id, 'name' => 'Haut fait '.$id], $achievementIds),
        ],
    ];

    $client->shouldReceive('getAsync')
        ->withArgs(fn (string $requested): bool => $requested === 'data/wow/title/'.$titleId)
        ->andReturnUsing(fn (): PromiseInterface => $body === null
            ? Create::rejectionFor(new Response(500))
            : Create::promiseFor(new Response(200, [], (string) json_encode($body))));
}

function importTitles(bool $force = false): void
{
    ob_start();
    resolve(TitleImporter::class)->import($force);
    ob_end_clean();
}

test('a title enters the catalogue with its names in both languages and the achievements that give it', function (): void {
    answerTitleIndex($this->client, [['id' => 813, 'name' => 'l’oreille attentive']], [['id' => 813, 'name' => 'Listener']]);
    answerTitleDetail($this->client, 813, [64139]);

    importTitles();

    $wowTitle = WowTitle::query()->findOrFail(813);

    expect($wowTitle->name_fr)->toBe('l’oreille attentive')
        ->and($wowTitle->name_en)->toBe('Listener')
        ->and($wowTitle->achievement_ids)->toBe([64139]);
});

test('a title given by no achievement is kept with no achievement', function (): void {
    answerTitleIndex($this->client, [['id' => 1, 'name' => 'soldat']]);
    $this->client->shouldReceive('getAsync')
        ->withArgs(fn (string $requested): bool => $requested === 'data/wow/title/1')
        ->andReturnUsing(fn (): PromiseInterface => Create::promiseFor(new Response(200, [], (string) json_encode(['id' => 1, 'name' => 'soldat']))));

    importTitles();

    expect(WowTitle::query()->findOrFail(1)->achievement_ids)->toBe([]);
});

test('a title examined by an earlier import is not fetched again, its names still refreshed', function (): void {
    WowTitle::query()->create(['id' => 813, 'name_fr' => 'ancien nom', 'name_en' => null, 'achievement_ids' => [64139]]);
    answerTitleIndex($this->client, [['id' => 813, 'name' => 'l’oreille attentive']], [['id' => 813, 'name' => 'Listener']]);
    $this->client->shouldNotReceive('getAsync');

    importTitles();

    expect(WowTitle::query()->findOrFail(813)->name_fr)->toBe('l’oreille attentive')
        ->and(WowTitle::query()->findOrFail(813)->achievement_ids)->toBe([64139]);
});

test('a forced import examines every title again', function (): void {
    WowTitle::query()->create(['id' => 813, 'name_fr' => 'l’oreille attentive', 'achievement_ids' => [1]]);
    answerTitleIndex($this->client, [['id' => 813, 'name' => 'l’oreille attentive']]);
    answerTitleDetail($this->client, 813, [64139]);

    importTitles(force: true);

    expect(WowTitle::query()->findOrFail(813)->achievement_ids)->toBe([64139]);
});

test('a title whose detail fails stays out, to be examined at the next import', function (): void {
    answerTitleIndex($this->client, [['id' => 813, 'name' => 'l’oreille attentive']]);
    answerTitleDetail($this->client, 813, null);

    importTitles();

    expect(WowTitle::query()->find(813))->toBeNull();
});

test('a title the index no longer lists leaves the catalogue', function (): void {
    WowTitle::query()->create(['id' => 9, 'name_fr' => 'retiré', 'achievement_ids' => []]);
    answerTitleIndex($this->client, [['id' => 813, 'name' => 'l’oreille attentive']]);
    answerTitleDetail($this->client, 813, [64139]);

    importTitles();

    expect(WowTitle::query()->find(9))->toBeNull();
});

test('an index that does not answer leaves the catalogue untouched', function (): void {
    WowTitle::query()->create(['id' => 813, 'name_fr' => 'l’oreille attentive', 'achievement_ids' => [64139]]);
    answerTitleIndex($this->client, null);

    importTitles();

    expect(WowTitle::query()->find(813))->not->toBeNull();
});
