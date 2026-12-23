<?php

declare(strict_types=1);

use App\Models\WowAchievement;
use App\Models\WowDecor;
use App\Models\WowMount;
use App\Models\WowPet;
use App\Models\WowProfession;
use App\Models\WowQuest;
use App\Models\WowRecipe;
use Illuminate\Support\Facades\App;

const SNIPPET_MIN_LENGTH = 120;
const SNIPPET_MAX_LENGTH = 160;
const WIDEST_PLAUSIBLE_COUNT = '99 999';

function seedSnippetCatalogue(): void
{
    WowMount::factory()->count(12)->create(['is_active' => true]);
    WowPet::factory()->count(11)->create(['is_active' => true]);
    WowAchievement::factory()->count(14)->create(['is_active' => true]);
    WowQuest::factory()->count(13)->create(['is_active' => true]);
    WowDecor::factory()->count(3)->create(['is_active' => true]);
    $tailoring = WowProfession::factory()->create(['name_fr' => 'Couture', 'name_en' => 'Tailoring']);
    WowRecipe::factory()->count(15)->create(['profession_id' => $tailoring->id, 'is_active' => true]);
    $alchemy = WowProfession::factory()->create(['name_fr' => 'Alchimie', 'name_en' => 'Alchemy']);
    WowRecipe::factory()->count(5)->create(['profession_id' => $alchemy->id, 'is_active' => true]);
}

/**
 * @return array{title: string, description: string}
 */
function snippetOf(string $path): array
{
    /** @var array{props: array{meta: array{title: string, description: string}}} $page */
    $page = test()->get($path)->assertOk()->viewData('page');

    return $page['props']['meta'];
}

test('a page with a low click rate describes itself in 120 to 160 characters', function (string $path): void {
    seedSnippetCatalogue();

    expect(mb_strlen(snippetOf($path)['description']))->toBeBetween(SNIPPET_MIN_LENGTH, SNIPPET_MAX_LENGTH);
})->with([
    '/', '/base-de-donnees', '/base-de-donnees/hauts-faits', '/base-de-donnees/quetes', '/base-de-donnees/professions',
    '/base-de-donnees/montures', '/base-de-donnees/mascottes', '/cgu',
    '/en', '/en/database', '/en/database/achievements', '/en/database/quests', '/en/database/professions',
    '/en/database/mounts', '/en/database/pets', '/en/terms',
]);

test('a description with counters stays under 160 characters with the widest counters', function (string $locale, string $key): void {
    App::setLocale($locale);

    $description = __($key, ['a' => WIDEST_PLAUSIBLE_COUNT, 'b' => WIDEST_PLAUSIBLE_COUNT]);

    expect(mb_strlen($description))->toBeLessThanOrEqual(SNIPPET_MAX_LENGTH);
})->with(['fr', 'en'])->with([
    'seo.database.achievements.all.description',
    'seo.database.quests.all.description',
    'seo.database.professions.all.description',
    'seo.database.mounts.all.description',
    'seo.database.pets.all.description',
]);

test('the french index titles of achievements, quests and professions give their count and say they are in french', function (string $path, string $title): void {
    seedSnippetCatalogue();

    expect(snippetOf($path)['title'])->toBe($title);
})->with([
    ['/base-de-donnees/hauts-faits', 'Hauts-faits WoW en français : 14 hauts-faits | WowPlanet'],
    ['/base-de-donnees/quetes', 'Quêtes WoW en français : 13 quêtes | WowPlanet'],
    ['/base-de-donnees/professions', 'Métiers WoW en français : 2 métiers, 20 recettes | WowPlanet'],
]);

test('the addons and pvp leaderboard titles say what the page holds', function (string $path, string $title): void {
    expect(snippetOf($path)['title'])->toBe($title);
})->with([
    ['/addons', 'Addons WoW : MapTidy, WhatTodo, TankTruckReverse | WowPlanet'],
    ['/en/addons', 'WoW addons: MapTidy, WhatTodo, TankTruckReverse | WowPlanet'],
    ['/classements-pvp', 'Classements PvP WoW : arène 2c2, 3c3, mêlée solo | WowPlanet'],
    ['/en/pvp-leaderboards', 'WoW PvP leaderboards: 2v2, 3v3 arena, Solo Shuffle | WowPlanet'],
]);
