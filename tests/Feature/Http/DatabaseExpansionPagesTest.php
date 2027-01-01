<?php

declare(strict_types=1);

use App\Application\Seo\ListingIndexability;
use App\Application\Seo\RobotsDirective;
use App\Domain\ValueObjects\ExpansionId;
use App\Models\WowAchievement;
use App\Models\WowProfession;
use App\Models\WowQuest;
use App\Models\WowRecipe;
use Inertia\Testing\AssertableInertia;

/**
 * @return array<string, string|null>
 */
function expansionPageMeta(string $path): array
{
    /** @var array{props: array{meta: array<string, string|null>}} $page */
    $page = test()->get($path)->assertOk()->viewData('page');

    return $page['props']['meta'];
}

test('every expansion keeps its address in both languages, empty or not', function (bool $filled): void {
    foreach (array_keys(ExpansionId::allSlugs()) as $expansionId) {
        if ($filled) {
            WowAchievement::factory()->create(['expansion_id' => $expansionId, 'is_active' => true]);
            WowQuest::factory()->create(['expansion_id' => $expansionId, 'is_active' => true]);
        }
    }

    foreach (ExpansionId::allSlugs() as $slug) {
        foreach (['/base-de-donnees/hauts-faits/', '/base-de-donnees/quetes/', '/en/database/achievements/', '/en/database/quests/'] as $section) {
            $this->get($section.$slug)->assertOk();
        }
    }
})->with(['empty' => false, 'filled' => true]);

test('the achievements of an expansion older than them are explained, a search included', function (string $path, string $expansionName): void {
    WowAchievement::factory()->create(['expansion_id' => ExpansionId::CLASSIC, 'is_active' => false]);
    WowAchievement::factory()->create(['expansion_id' => ExpansionId::WRATH_OF_THE_LICH_KING, 'is_active' => true]);

    $this->get($path)->assertOk()->assertInertia(fn (AssertableInertia $assertableInertia): AssertableInertia => $assertableInertia
        ->where('empty_reason', 'predates_achievements')
        ->where('expansion_name', $expansionName)
        ->where('meta.introduction', null)
        ->where('total', 0));
})->with([
    ['/base-de-donnees/hauts-faits/classic', 'Classic'],
    ['/base-de-donnees/hauts-faits/classic?search=kodo', 'Classic'],
    ['/en/database/achievements/burning-crusade', 'The Burning Crusade'],
]);

test('an achievement back in an emptied expansion is listed without the explanation, a fruitless search included', function (string $query, int $total): void {
    WowAchievement::factory()->create(['expansion_id' => ExpansionId::CLASSIC, 'name_fr' => 'Explorateur', 'is_active' => true]);

    $this->get('/base-de-donnees/hauts-faits/classic'.$query)->assertOk()->assertInertia(fn (AssertableInertia $assertableInertia): AssertableInertia => $assertableInertia
        ->where('empty_reason', null)
        ->where('meta.introduction', '1 hauts-faits de Classic.')
        ->where('total', $total));
})->with([['', 1], ['?search=introuvable', 0]]);

test('the unclassified achievements page says that all of them have an expansion', function (): void {
    $this->get('/en/database/achievements/non-classe')->assertOk()->assertInertia(fn (AssertableInertia $assertableInertia): AssertableInertia => $assertableInertia
        ->where('empty_reason', 'all_dated')
        ->where('expansion_name', 'Uncategorized')
        ->where('meta.introduction', null));
});

test('an empty page names its expansion whatever the collection, the whole section none', function (): void {
    $this->get('/base-de-donnees/hauts-faits/cataclysm')->assertInertia(fn (AssertableInertia $assertableInertia): AssertableInertia => $assertableInertia
        ->where('expansion_name', 'Cataclysm')->where('empty_reason', null));
    $this->get('/base-de-donnees/quetes/non-classe')->assertInertia(fn (AssertableInertia $assertableInertia): AssertableInertia => $assertableInertia
        ->where('expansion_name', 'Non classé'));
    $this->get('/base-de-donnees/hauts-faits')->assertInertia(fn (AssertableInertia $assertableInertia): AssertableInertia => $assertableInertia
        ->where('expansion_name', null)->where('empty_reason', null));
});

test('the unclassified quests have texts of their own', function (string $path, int $count, array $texts): void {
    WowQuest::factory()->count($count)->create(['expansion_id' => ExpansionId::UNCLASSIFIED, 'is_active' => true]);

    expect(expansionPageMeta($path))->toMatchArray($texts);
})->with([
    'french, many' => ['/base-de-donnees/quetes/non-classe', 24, [
        'heading' => 'Quêtes non classées',
        'introduction' => '24 quêtes dont l’extension n’est pas connue.',
        'title' => 'Quêtes WoW non classées : 24 quêtes | WowPlanet',
        'description' => 'Les 24 quêtes de World of Warcraft dont l’extension n’est pas connue, triées par zone avec liens Wowhead.',
        'robots' => RobotsDirective::Indexable->value,
    ]],
    'french, one' => ['/base-de-donnees/quetes/non-classe', 1, [
        'heading' => 'Quêtes non classées',
        'introduction' => '1 quête dont l’extension n’est pas connue.',
        'title' => 'Quêtes WoW non classées : 1 quête | WowPlanet',
        'description' => '1 quête de World of Warcraft dont l’extension n’est pas connue, triée par zone avec lien Wowhead.',
    ]],
    'english, many' => ['/en/database/quests/non-classe', 24, [
        'heading' => 'Uncategorized quests',
        'introduction' => '24 quests whose expansion is not known.',
        'title' => 'Uncategorized WoW quests: 24 quests | WowPlanet',
        'description' => 'The 24 World of Warcraft quests whose expansion is not known, sorted by zone with Wowhead links.',
    ]],
    'english, one' => ['/en/database/quests/non-classe', 1, [
        'introduction' => '1 quest whose expansion is not known.',
        'title' => 'Uncategorized WoW quests: 1 quest | WowPlanet',
        'description' => '1 World of Warcraft quest whose expansion is not known, sorted by zone with a Wowhead link.',
    ]],
]);

test('the unclassified achievements have texts of their own', function (string $path, int $count, array $texts): void {
    WowAchievement::factory()->count($count)->create(['expansion_id' => ExpansionId::UNCLASSIFIED, 'is_active' => true]);

    expect(expansionPageMeta($path))->toMatchArray($texts);
})->with([
    'french, many' => ['/base-de-donnees/hauts-faits/non-classe', 2, [
        'heading' => 'Hauts-faits non classés',
        'introduction' => '2 hauts-faits dont l’extension n’est pas connue.',
        'title' => 'Hauts-faits WoW non classés : 2 hauts-faits | WowPlanet',
        'description' => 'Les 2 hauts-faits de World of Warcraft dont l’extension n’est pas connue, avec leurs points et liens Wowhead.',
    ]],
    'french, one' => ['/base-de-donnees/hauts-faits/non-classe', 1, [
        'introduction' => '1 haut-fait dont l’extension n’est pas connue.',
        'title' => 'Hauts-faits WoW non classés : 1 haut-fait | WowPlanet',
        'description' => '1 haut-fait de World of Warcraft dont l’extension n’est pas connue, avec ses points et son lien Wowhead.',
    ]],
    'english, many' => ['/en/database/achievements/non-classe', 2, [
        'heading' => 'Uncategorized achievements',
        'introduction' => '2 achievements whose expansion is not known.',
        'title' => 'Uncategorized WoW achievements: 2 achievements | WowPlanet',
        'description' => 'The 2 World of Warcraft achievements whose expansion is not known, with their points and Wowhead links.',
    ]],
    'english, one' => ['/en/database/achievements/non-classe', 1, [
        'introduction' => '1 achievement whose expansion is not known.',
        'title' => 'Uncategorized WoW achievements: 1 achievement | WowPlanet',
        'description' => '1 World of Warcraft achievement whose expansion is not known, with its points and Wowhead link.',
    ]],
]);

test('the unclassified group is named in the language of the page', function (string $section, string $label, string $otherLabel): void {
    $wowProfession = WowProfession::factory()->create(['name_fr' => 'Alchimie', 'name_en' => 'Alchemy']);
    WowQuest::factory()->count(ListingIndexability::MINIMUM_ITEMS)->create(['expansion_id' => ExpansionId::UNCLASSIFIED, 'is_active' => true]);
    WowAchievement::factory()->create(['expansion_id' => ExpansionId::UNCLASSIFIED, 'is_active' => true]);
    WowRecipe::factory()->create(['profession_id' => $wowProfession->id, 'expansion_id' => ExpansionId::UNCLASSIFIED, 'is_active' => true]);

    $this->get($section)->assertOk()->assertDontSee($otherLabel)->assertInertia(fn (AssertableInertia $assertableInertia): AssertableInertia => $assertableInertia
        ->where('subCategories.quests.0.name', $label)
        ->where('subCategories.achievements.0.name', $label)
        ->etc());
})->with([
    ['/base-de-donnees/quetes/non-classe', 'Non classé', 'Uncategorized'],
    ['/en/database/quests/non-classe', 'Uncategorized', 'Non classé'],
    ['/en/database/achievements/non-classe', 'Uncategorized', 'Non classé'],
]);

test('the recipe filter names the unclassified group in the language of the page', function (string $path, string $label): void {
    $wowProfession = WowProfession::factory()->create(['name_fr' => 'Alchimie', 'name_en' => 'Alchemy']);
    WowRecipe::factory()->create(['profession_id' => $wowProfession->id, 'expansion_id' => ExpansionId::UNCLASSIFIED, 'is_active' => true]);

    $this->get($path)->assertOk()->assertInertia(fn (AssertableInertia $assertableInertia): AssertableInertia => $assertableInertia
        ->where('recipes.expansions.0.name', $label));
})->with([
    ['/base-de-donnees/professions/alchimie', 'Non classé'],
    ['/en/database/professions/alchimie', 'Uncategorized'],
]);
