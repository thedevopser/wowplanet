<?php

declare(strict_types=1);

use App\Domain\ValueObjects\TaleboundRewardKind;
use App\Infrastructure\Blizzard\BlizzardApiClient;
use App\Infrastructure\Blizzard\Importers\TaleboundImporter;
use App\Models\WowAchievement;
use App\Models\WowMount;
use App\Models\WowPet;
use App\Models\WowTaleboundReward;
use App\Models\WowTitle;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Mockery\MockInterface;

const TALEBOUND_MOUNT_SOURCE = '|cFFFFD200Talebound|r';
const TALEBOUND_PET_SOURCE = '|cFFFFD200Vendor: Talebound|r ';
const TALEBOUND_TOY_SOURCE = '|cFFFFD200Game Mode: |rTalebound';

beforeEach(function (): void {
    Sleep::fake();

    /** @var BlizzardApiClient&MockInterface $client */
    $client = $this->mock(BlizzardApiClient::class);
    $this->client = $client;
});

function referenceMount(int $id, string $sourceText): void
{
    DB::table('wow_ref_mount')->insert(['id' => $id, 'source_spell_id' => null, 'source_text_lang' => $sourceText]);
}

function referencePet(int $id, string $sourceText): void
{
    DB::table('wow_ref_battle_pet_species')->insert(['id' => $id, 'source_text_lang' => $sourceText]);
}

function referenceToy(int $id, int $itemId, string $sourceText): void
{
    DB::table('wow_ref_toy')->insert(['id' => $id, 'item_id' => $itemId, 'source_text_lang' => $sourceText]);
}

/**
 * @param  array<string, mixed>|null  $body  null for a failed call
 */
function answerAsync(MockInterface $client, string $endpoint, ?array $body, ?string $locale = null): void
{
    $client->shouldReceive('getAsync')
        ->withArgs(fn (string $requested, array $query = []): bool => $requested === $endpoint && ($query['locale'] ?? null) === $locale)
        ->andReturnUsing(fn (): PromiseInterface => $body === null
            ? Create::rejectionFor(new Response(500))
            : Create::promiseFor(new Response(200, [], (string) json_encode($body))));
}

function answerToy(MockInterface $client, int $toyId, int $itemId, string $nameFr, string $nameEn, string $iconUrl): void
{
    answerAsync($client, 'data/wow/toy/'.$toyId, ['id' => $toyId, 'item' => ['id' => $itemId, 'name' => $nameFr]]);
    answerAsync($client, 'data/wow/toy/'.$toyId, ['id' => $toyId, 'item' => ['id' => $itemId, 'name' => $nameEn]], 'en_US');
    answerAsync($client, 'data/wow/media/item/'.$itemId, ['assets' => [['key' => 'icon', 'value' => $iconUrl]]]);
}

function importTalebound(): void
{
    ob_start();
    resolve(TaleboundImporter::class)->import();
    ob_end_clean();
}

function reward(TaleboundRewardKind $taleboundRewardKind, int $blizzardId): ?WowTaleboundReward
{
    return WowTaleboundReward::query()
        ->where('kind', $taleboundRewardKind)
        ->where('blizzard_id', $blizzardId)
        ->first();
}

test('a mount the client marks as Talebound enters the catalogue with the names and icon of the mount catalogue', function (): void {
    referenceMount(3000, TALEBOUND_MOUNT_SOURCE);
    WowMount::factory()->create(['id' => 3000, 'name_fr' => 'Livre d’histoires lié à l’ombre', 'name_en' => 'Shadowbound Storybook', 'icon_url' => 'https://render.example/storybook.jpg']);

    importTalebound();

    $reward = reward(TaleboundRewardKind::Mount, 3000);

    expect($reward)->not->toBeNull()
        ->and($reward?->name_fr)->toBe('Livre d’histoires lié à l’ombre')
        ->and($reward?->name_en)->toBe('Shadowbound Storybook')
        ->and($reward?->icon_url)->toBe('https://render.example/storybook.jpg')
        ->and($reward?->item_id)->toBeNull()
        ->and($reward?->achievement_id)->toBeNull();
});

test('a pet the client marks as Talebound enters the catalogue with the names and icon of the pet catalogue', function (): void {
    referencePet(5171, TALEBOUND_PET_SOURCE);
    WowPet::factory()->create(['id' => 5171, 'name_fr' => 'Zyg’ee', 'name_en' => 'Zyg’ee', 'icon_url' => 'https://render.example/zygee.jpg']);

    importTalebound();

    expect(reward(TaleboundRewardKind::Pet, 5171)?->icon_url)->toBe('https://render.example/zygee.jpg');
});

test('a collectible from anywhere else stays out of the catalogue', function (): void {
    referenceMount(2161, '|cFFFFD200Vendor: |rTrading Post');
    WowMount::factory()->create(['id' => 2161]);
    referencePet(39, '|cFFFFD200Profession: |rEngineering');
    WowPet::factory()->create(['id' => 39]);

    importTalebound();

    expect(WowTaleboundReward::query()->count())->toBe(0);
});

test('a marked mount the mount catalogue does not hold yet is left out rather than entered without a name', function (): void {
    referenceMount(3200, TALEBOUND_MOUNT_SOURCE);

    importTalebound();

    expect(reward(TaleboundRewardKind::Mount, 3200))->toBeNull();
});

test('a marked toy takes its French and English names from the toy detail and its icon from the item media', function (): void {
    referenceToy(1793, 288912, TALEBOUND_TOY_SOURCE);
    answerToy($this->client, 1793, 288912, 'Pierre de foyer maudite des forêts', 'Wood-Cursed Hearthstone', 'https://render.example/hearthstone.jpg');

    importTalebound();

    $reward = reward(TaleboundRewardKind::Toy, 1793);

    expect($reward?->name_fr)->toBe('Pierre de foyer maudite des forêts')
        ->and($reward?->name_en)->toBe('Wood-Cursed Hearthstone')
        ->and($reward?->item_id)->toBe(288912)
        ->and($reward?->icon_url)->toBe('https://render.example/hearthstone.jpg');
});

test('a toy whose detail fails keeps what the catalogue already knew of it', function (): void {
    referenceToy(1793, 288912, TALEBOUND_TOY_SOURCE);
    WowTaleboundReward::query()->create(['kind' => TaleboundRewardKind::Toy, 'blizzard_id' => 1793, 'item_id' => 288912, 'name_fr' => 'Pierre de foyer maudite des forêts', 'name_en' => 'Wood-Cursed Hearthstone', 'icon_url' => 'https://render.example/hearthstone.jpg']);
    answerAsync($this->client, 'data/wow/toy/1793', null);
    answerAsync($this->client, 'data/wow/toy/1793', null, 'en_US');
    answerAsync($this->client, 'data/wow/media/item/288912', null);

    importTalebound();

    expect(reward(TaleboundRewardKind::Toy, 1793)?->name_fr)->toBe('Pierre de foyer maudite des forêts')
        ->and(reward(TaleboundRewardKind::Toy, 1793)?->icon_url)->toBe('https://render.example/hearthstone.jpg');
});

test('a new toy whose detail fails is left out until a detail names it', function (): void {
    referenceToy(1790, 288899, TALEBOUND_TOY_SOURCE);
    answerAsync($this->client, 'data/wow/toy/1790', null);
    answerAsync($this->client, 'data/wow/toy/1790', null, 'en_US');
    answerAsync($this->client, 'data/wow/media/item/288899', null);

    importTalebound();

    expect(reward(TaleboundRewardKind::Toy, 1790))->toBeNull();
});

test('a reward the client no longer marks leaves the catalogue', function (): void {
    referenceMount(3000, '|cFFFFD200Vendor: |rTrading Post');
    WowMount::factory()->create(['id' => 3000]);
    WowTaleboundReward::query()->create(['kind' => TaleboundRewardKind::Mount, 'blizzard_id' => 3000, 'name_fr' => 'Ancienne']);

    importTalebound();

    expect(reward(TaleboundRewardKind::Mount, 3000))->toBeNull();
});

test('a title given by a Talebound achievement enters the catalogue with that achievement and its icon', function (): void {
    WowAchievement::factory()->create(['id' => 64139, 'category_name_en' => 'Talebound', 'icon_url' => 'https://render.example/listener.jpg']);
    WowTitle::query()->create(['id' => 813, 'name_fr' => 'l’oreille attentive', 'name_en' => 'Listener', 'achievement_ids' => [64139]]);

    importTalebound();

    $reward = reward(TaleboundRewardKind::Title, 813);

    expect($reward?->name_fr)->toBe('l’oreille attentive')
        ->and($reward?->name_en)->toBe('Listener')
        ->and($reward?->achievement_id)->toBe(64139)
        ->and($reward?->icon_url)->toBe('https://render.example/listener.jpg');
});

test('a title given by an achievement outside Talebound, or by none, stays out', function (): void {
    WowAchievement::factory()->create(['id' => 6, 'category_name_en' => 'Character']);
    WowTitle::query()->create(['id' => 1, 'name_fr' => 'soldat', 'achievement_ids' => [6]]);
    WowTitle::query()->create(['id' => 2, 'name_fr' => 'champion', 'achievement_ids' => []]);

    importTalebound();

    expect(WowTaleboundReward::query()->where('kind', TaleboundRewardKind::Title)->count())->toBe(0);
});

test('a title no longer given by a Talebound achievement leaves the catalogue', function (): void {
    WowTaleboundReward::query()->create(['kind' => TaleboundRewardKind::Title, 'blizzard_id' => 813, 'name_fr' => 'l’oreille attentive', 'achievement_id' => 64139]);

    importTalebound();

    expect(reward(TaleboundRewardKind::Title, 813))->toBeNull();
});

test('a reward the import finds unchanged is not written again, so the report does not count it as updated', function (): void {
    referenceMount(3000, TALEBOUND_MOUNT_SOURCE);
    WowMount::factory()->create(['id' => 3000, 'name_fr' => 'Livre', 'name_en' => 'Storybook', 'icon_url' => null]);
    Date::setTestNow('2026-12-01 10:00:00');
    importTalebound();

    Date::setTestNow('2026-12-05 10:00:00');
    importTalebound();

    expect(reward(TaleboundRewardKind::Mount, 3000)?->updated_at?->toDateString())->toBe('2026-12-01');
});

test('the import tells how many rewards of each kind the catalogue holds', function (): void {
    referenceMount(3000, TALEBOUND_MOUNT_SOURCE);
    WowMount::factory()->create(['id' => 3000]);
    referencePet(5171, TALEBOUND_PET_SOURCE);
    WowPet::factory()->create(['id' => 5171]);

    ob_start();
    resolve(TaleboundImporter::class)->import();
    $output = (string) ob_get_clean();

    expect($output)->toContain('Talebound catalogue: 1 mounts, 1 pets, 0 toys, 0 titles.');
});
