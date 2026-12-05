<?php

declare(strict_types=1);

use App\Application\Services\Progress\TaleboundProgressAggregator;
use App\Domain\ValueObjects\TaleboundRewardKind;
use App\Models\WowAchievement;
use App\Models\WowMount;
use App\Models\WowPet;
use App\Models\WowTaleboundReward;

/**
 * @param  array<string, mixed>  $attributes
 */
function taleboundReward(TaleboundRewardKind $taleboundRewardKind, int $blizzardId, array $attributes = []): void
{
    WowTaleboundReward::factory()->create(['kind' => $taleboundRewardKind, 'blizzard_id' => $blizzardId, ...$attributes]);
}

/**
 * @param  list<array{kind: string, available: bool, owned: int, total: int, items: list<array{id: int, name: string, icon_url: string|null, wowhead: string|null, is_completed: bool|null}>}>  $kinds
 * @return array{kind: string, available: bool, owned: int, total: int, items: list<array{id: int, name: string, icon_url: string|null, wowhead: string|null, is_completed: bool|null}>}
 */
function kindBlock(array $kinds, TaleboundRewardKind $taleboundRewardKind): array
{
    foreach ($kinds as $kind) {
        if ($kind['kind'] === $taleboundRewardKind->value) {
            return $kind;
        }
    }

    throw new RuntimeException('No block for '.$taleboundRewardKind->value);
}

test('each kind tells what the character owns of the Talebound rewards, item by item', function (): void {
    WowMount::factory()->create(['id' => 3000, 'source_spell_id' => 1_250_000]);
    WowMount::factory()->create(['id' => 3134, 'source_spell_id' => null]);
    taleboundReward(TaleboundRewardKind::Mount, 3000, ['name_fr' => 'Livre d’histoires lié à l’ombre', 'name_en' => 'Shadowbound Storybook', 'icon_url' => 'https://render.example/book.jpg']);
    taleboundReward(TaleboundRewardKind::Mount, 3134, ['name_fr' => 'Broyeur taillé dans la pierre']);

    $block = resolve(TaleboundProgressAggregator::class)->aggregate([3000, 6], [], [], [], []);

    expect(kindBlock($block['kinds'], TaleboundRewardKind::Mount))->toBe([
        'kind' => 'mount',
        'available' => true,
        'owned' => 1,
        'total' => 2,
        'items' => [
            ['id' => 3000, 'name' => 'Livre d’histoires lié à l’ombre', 'icon_url' => 'https://render.example/book.jpg', 'wowhead' => 'spell=1250000', 'is_completed' => true],
            ['id' => 3134, 'name' => 'Broyeur taillé dans la pierre', 'icon_url' => null, 'wowhead' => null, 'is_completed' => false],
        ],
    ]);
});

test('each kind links to Wowhead the way Wowhead knows it', function (): void {
    WowPet::factory()->create(['id' => 5171, 'creature_id' => 250_001]);
    taleboundReward(TaleboundRewardKind::Pet, 5171);
    taleboundReward(TaleboundRewardKind::Toy, 1793, ['item_id' => 288_912]);
    taleboundReward(TaleboundRewardKind::Title, 813, ['achievement_id' => 64139]);

    $kinds = resolve(TaleboundProgressAggregator::class)->aggregate([], [], [], [], [])['kinds'];

    expect(kindBlock($kinds, TaleboundRewardKind::Pet)['items'][0]['wowhead'])->toBe('npc=250001')
        ->and(kindBlock($kinds, TaleboundRewardKind::Toy)['items'][0]['wowhead'])->toBe('item=288912')
        ->and(kindBlock($kinds, TaleboundRewardKind::Title)['items'][0]['wowhead'])->toBe('achievement=64139');
});

test('the names follow the language of the page', function (): void {
    app()->setLocale('en');
    taleboundReward(TaleboundRewardKind::Toy, 1793, ['name_fr' => 'Pierre de foyer maudite des forêts', 'name_en' => 'Wood-Cursed Hearthstone']);
    WowAchievement::factory()->create(['id' => 64139, 'name_fr' => 'Des histoires à partager', 'name_en' => 'Stories to Share', 'category_name_en' => 'Talebound']);

    $block = resolve(TaleboundProgressAggregator::class)->aggregate([], [], [1793], [], []);

    expect(kindBlock($block['kinds'], TaleboundRewardKind::Toy)['items'][0]['name'])->toBe('Wood-Cursed Hearthstone')
        ->and($block['achievements']['items'][0]['name'])->toBe('Stories to Share');
});

test('a kind whose possessions are unknown is unavailable, its items neither owned nor missing', function (): void {
    taleboundReward(TaleboundRewardKind::Title, 811);
    taleboundReward(TaleboundRewardKind::Title, 812);

    $title = kindBlock(resolve(TaleboundProgressAggregator::class)->aggregate([], [], [], null, [])['kinds'], TaleboundRewardKind::Title);

    expect($title)->toMatchArray(['available' => false, 'owned' => 0, 'total' => 2])
        ->and(array_column($title['items'], 'is_completed'))->toBe([null, null]);
});

test('the achievements of the Talebound category are counted and listed, the others left out', function (): void {
    WowAchievement::factory()->create(['id' => 63729, 'name_fr' => 'Le géant du bois de Verchardon', 'category_name_en' => 'Talebound', 'icon_url' => 'https://render.example/giant.jpg']);
    WowAchievement::factory()->create(['id' => 64139, 'name_fr' => 'Des histoires à partager', 'category_name_en' => 'Talebound']);
    WowAchievement::factory()->create(['id' => 6, 'category_name_en' => 'Character']);

    $achievements = resolve(TaleboundProgressAggregator::class)->aggregate([], [], [], [], [64139, 6])['achievements'];

    expect($achievements)->toBe([
        'available' => true,
        'completed' => 1,
        'total' => 2,
        'items' => [
            ['id' => 63729, 'name' => 'Le géant du bois de Verchardon', 'icon_url' => 'https://render.example/giant.jpg', 'is_completed' => false],
            ['id' => 64139, 'name' => 'Des histoires à partager', 'icon_url' => null, 'is_completed' => true],
        ],
    ]);
});

test('an empty catalogue gives an empty block rather than an error', function (): void {
    $block = resolve(TaleboundProgressAggregator::class)->aggregate([], [], null, null, []);

    expect(array_column($block['kinds'], 'total'))->toBe([0, 0, 0, 0])
        ->and(array_column($block['kinds'], 'items'))->toBe([[], [], [], []])
        ->and($block['achievements'])->toBe(['available' => true, 'completed' => 0, 'total' => 0, 'items' => []]);
});

test('unknown mounts, pets or achievements leave them unavailable', function (): void {
    taleboundReward(TaleboundRewardKind::Mount, 3000);
    WowAchievement::factory()->create(['id' => 64139, 'category_name_en' => 'Talebound']);

    $block = resolve(TaleboundProgressAggregator::class)->aggregate(null, null, [], [], null);

    expect(array_column($block['kinds'], 'available', 'kind'))->toBe(['mount' => false, 'pet' => false, 'toy' => true, 'title' => true])
        ->and($block['achievements'])->toMatchArray(['available' => false, 'completed' => 0, 'total' => 1])
        ->and($block['achievements']['items'][0]['is_completed'])->toBeNull();
});
