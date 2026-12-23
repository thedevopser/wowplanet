<?php

declare(strict_types=1);

use App\Application\Seo\ListingCollection;
use App\Application\Seo\ListingScope;
use App\Domain\ValueObjects\ObtainingSource;
use App\Models\WowAchievement;
use App\Models\WowAppearance;
use App\Models\WowDecor;
use App\Models\WowMount;
use App\Models\WowPet;
use App\Models\WowProfession;
use App\Models\WowQuest;
use App\Models\WowRecipe;
use Inertia\Testing\AssertableInertia as Assert;

function expectIntroduction(string $path, string $introduction): void
{
    test()->get($path)
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert->where('meta.introduction', $introduction));
}

function seedBattleForAzerothMounts(): void
{
    WowMount::factory()->count(3)->create(['category' => 'Battle for Azeroth', 'source' => 'Vendor', 'is_active' => true]);
    WowMount::factory()->count(2)->create(['category' => 'Battle for Azeroth', 'source' => 'Achievement', 'is_active' => true]);
    WowMount::factory()->create(['category' => 'Battle for Azeroth', 'source' => null, 'is_active' => true]);
    WowMount::factory()->create(['category' => 'Battle for Azeroth', 'source' => 'Raid Drop', 'is_active' => false]);
    WowMount::factory()->count(4)->create(['category' => 'Racial', 'source' => 'Human', 'is_active' => true]);
}

test('a listing cut by an expansion names its count, its expansion and its main sources', function (): void {
    seedBattleForAzerothMounts();

    expectIntroduction('/base-de-donnees/montures/battle-for-azeroth', '6 montures de Battle for Azeroth, surtout obtenues auprès de vendeurs et par des hauts-faits.');
});

test('the introduction is written in english on the english page', function (): void {
    seedBattleForAzerothMounts();

    expectIntroduction('/en/database/mounts/battle-for-azeroth', '6 Battle for Azeroth mounts, mostly obtained from vendors and through achievements.');
});

test('a whole section counts every active item of its collection', function (): void {
    seedBattleForAzerothMounts();

    expectIntroduction('/base-de-donnees/montures', '10 montures, toutes catégories confondues, surtout obtenues auprès de vendeurs et par des hauts-faits.');
});

test('a themed category is named as a category, and a listing without known source stops before the sources', function (): void {
    WowDecor::factory()->count(5)->create(['category' => 'Limited Time', 'source' => 'Undiscovered Sources', 'is_active' => true]);

    expectIntroduction('/base-de-donnees/decorations/limited-time', '5 décorations de la catégorie Durée limitée.');
});

test('a pet listing names its sources too', function (): void {
    WowPet::factory()->count(4)->create(['category' => 'World Events', 'source' => 'Darkmoon Faire', 'is_active' => true]);
    WowPet::factory()->count(2)->create(['category' => 'World Events', 'source' => 'Pet Charm', 'is_active' => true]);
    WowPet::factory()->create(['category' => 'World Events', 'source' => 'Treasure', 'is_active' => true]);

    expectIntroduction('/base-de-donnees/mascottes/world-events', '7 mascottes de la catégorie Événements mondiaux, surtout obtenues pendant les événements mondiaux, par les combats de mascottes et dans des trésors.');
});

test('achievements and quests are told apart by their expansion', function (): void {
    WowAchievement::factory()->count(5)->create(['expansion_id' => 10, 'is_active' => true]);
    WowQuest::factory()->count(6)->create(['expansion_id' => 10, 'is_active' => true]);
    WowQuest::factory()->count(2)->create(['expansion_id' => 9, 'is_active' => true]);

    expectIntroduction('/base-de-donnees/hauts-faits/the-war-within', '5 hauts-faits de The War Within.');
    expectIntroduction('/base-de-donnees/quetes/the-war-within', '6 quêtes de The War Within.');
    expectIntroduction('/base-de-donnees/quetes', '8 quêtes, toutes extensions confondues.');
});

test('the introduction describes the listing, not the search typed over it', function (): void {
    WowQuest::factory()->count(6)->create(['expansion_id' => 10, 'is_active' => true]);

    expectIntroduction('/base-de-donnees/quetes/the-war-within?search=introuvable&page=2', '6 quêtes de The War Within.');
});

test('wardrobe appearances are told apart by their slot', function (): void {
    WowAppearance::factory()->count(5)->create(['slot' => 'CHEST', 'is_active' => true]);

    expectIntroduction('/base-de-donnees/garde-robe/chest', '5 apparences de garde-robe pour l’emplacement Torse.');
    expectIntroduction('/en/database/appearances/chest', '5 wardrobe appearances for the Chest slot.');
});

test('recipes are told apart by their profession', function (): void {
    $wowProfession = WowProfession::factory()->create(['name_fr' => 'Forge', 'name_en' => 'Blacksmithing', 'type' => 'primary', 'is_active' => true]);
    WowRecipe::factory()->count(5)->create(['profession_id' => $wowProfession->id, 'is_active' => true]);

    expectIntroduction('/base-de-donnees/professions/forge', '5 recettes du métier Forge.');
    expectIntroduction('/en/database/professions/forge', '5 Blacksmithing recipes.');
    expectIntroduction('/base-de-donnees/professions', '5 recettes, tous métiers confondus.');
});

test('a listing kept out of the index keeps its introduction', function (): void {
    WowMount::factory()->count(2)->create(['category' => 'PVP', 'source' => 'Gladiator', 'is_active' => true]);

    $this->get('/base-de-donnees/montures/pvp')
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->where('meta.robots', 'noindex')
            ->where('meta.introduction', '2 montures de la catégorie JcJ, surtout obtenues en JcJ.')
        );
});

test('every sentence of an introduction exists in french and in english', function (string $locale): void {
    $keys = [
        'database.intro.with_sources',
        'database.intro.without_sources',
        'database.intro.sources.two',
        'database.intro.sources.three',
        ...array_map(fn (ObtainingSource $obtainingSource): string => 'database.intro.source.'.$obtainingSource->value, ObtainingSource::cases()),
    ];

    foreach (ListingCollection::cases() as $listingCollection) {
        foreach ([ListingScope::Section, ...$listingCollection->scopes()] as $listingScope) {
            $keys[] = sprintf('database.intro.%s.%s', $listingCollection->value, $listingScope->value);
        }
    }

    foreach ($keys as $key) {
        expect(__($key, locale: $locale))->not->toBe($key);
    }
})->with(['fr', 'en']);
