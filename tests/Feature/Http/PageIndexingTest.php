<?php

declare(strict_types=1);

use App\Application\DTOs\CharacterProfileDTO;
use App\Application\Seo\ListingIndexability;
use App\Application\Services\CharacterProfileService;
use App\Application\Services\UserCharacterService;
use App\Models\WowAchievement;
use App\Models\WowAppearance;
use App\Models\WowDecor;
use App\Models\WowMount;
use App\Models\WowPet;
use App\Models\WowProfession;
use App\Models\WowQuest;
use App\Models\WowRecipe;
use Mockery\Expectation;

const INDEXABLE_ROBOTS_META = '<meta name="robots" content="max-image-preview:large">';

const NOINDEX_ROBOTS_META = '<meta name="robots" content="noindex">';

function stubAnonymousVisitorWithProfile(): void
{
    $auth = test()->mock(UserCharacterService::class);
    /** @var Expectation $authExp */
    $authExp = $auth->shouldReceive('isAuthenticated');
    $authExp->andReturnFalse();

    $profiles = test()->mock(CharacterProfileService::class);
    /** @var Expectation $profileExp */
    $profileExp = $profiles->shouldReceive('getProfile');
    $profileExp->andReturn(new CharacterProfileDTO(
        name: 'Thrall',
        realm: 'Hyjal',
        race: 'Orc',
        class: 'Chaman',
        classId: 7,
        level: 80,
        ilvl: 620,
        faction: 'Horde',
        avatarUrl: 'https://example.com/avatar.jpg',
        classIconUrl: 'https://example.com/class-icon.jpg',
        collections: [],
        mountsCount: 150,
        petsCount: 80,
    ));
}

test('a character sheet is kept out of the index in both languages', function (string $url): void {
    stubAnonymousVisitorWithProfile();

    $content = (string) $this->get($url)->assertOk()->getContent();

    expect($content)->toContain(NOINDEX_ROBOTS_META)
        ->not->toContain(INDEXABLE_ROBOTS_META)
        ->toContain('"@type":"ProfilePage"');
})->with(['/character/hyjal/thrall', '/en/character/hyjal/thrall']);

test('a character that cannot be found is kept out of the index in both languages', function (string $url): void {
    $content = (string) $this->get($url)->assertNotFound()->getContent();

    expect($content)->toContain(NOINDEX_ROBOTS_META);
})->with(['/character/hyjal/x', '/en/character/hyjal/x']);

test('the account hub is kept out of the index in both languages', function (string $url): void {
    $content = (string) $this->withSession(['blizzard_user_token' => 'fake-token'])
        ->get($url)
        ->assertOk()
        ->getContent();

    expect($content)->toContain(NOINDEX_ROBOTS_META)
        ->not->toContain(INDEXABLE_ROBOTS_META);
})->with(['/mon-compte', '/mon-compte/score', '/en/my-account', '/en/my-account/talebound']);

test('the sign-in invitation of the account hub is kept out of the index in both languages', function (string $url): void {
    $content = (string) $this->get($url)->assertOk()->getContent();

    expect($content)->toContain(NOINDEX_ROBOTS_META)
        ->not->toContain(INDEXABLE_ROBOTS_META);
})->with(['/mon-compte', '/mon-compte/score', '/en/my-account', '/en/my-account/talebound']);

test('a public page keeps its indexable robots meta', function (string $url): void {
    WowMount::factory()->count(5)->create(['category' => 'Volantes', 'is_active' => true]);

    $content = (string) $this->get($url)->assertOk()->getContent();

    expect($content)->toContain(INDEXABLE_ROBOTS_META)
        ->not->toContain('noindex');
})->with(['/', '/en', '/faq', '/base-de-donnees', '/base-de-donnees/montures', '/base-de-donnees/montures/volantes', '/en/database/mounts/volantes']);

/**
 * @return array<string, array{string, string, Closure(int): void}>
 */
function databaseListings(): array
{
    return [
        'mounts category' => ['/base-de-donnees/montures/volantes', '/en/database/mounts/volantes', fn (int $count) => WowMount::factory()->count($count)->create(['category' => 'Volantes'])],
        'pets category' => ['/base-de-donnees/mascottes/todo', '/en/database/pets/todo', fn (int $count) => WowPet::factory()->count($count)->create(['category' => 'TODO'])],
        'decors category' => ['/base-de-donnees/decorations/undiscovered', '/en/database/decor/undiscovered', fn (int $count) => WowDecor::factory()->count($count)->create(['category' => 'Undiscovered'])],
        'wardrobe slot' => ['/base-de-donnees/garde-robe/head', '/en/database/appearances/head', fn (int $count) => WowAppearance::factory()->count($count)->create(['slot' => 'HEAD'])],
        'achievements of an expansion' => ['/base-de-donnees/hauts-faits/legion', '/en/database/achievements/legion', fn (int $count) => WowAchievement::factory()->count($count)->create(['expansion_id' => 6])],
        'quests of an expansion' => ['/base-de-donnees/quetes/legion', '/en/database/quests/legion', fn (int $count) => WowQuest::factory()->count($count)->create(['expansion_id' => 6])],
        'recipes of a profession' => ['/base-de-donnees/professions/alchimie', '/en/database/professions/alchimie', function (int $count): void {
            $profession = WowProfession::factory()->create(['name_fr' => 'Alchimie', 'type' => 'primary']);
            WowRecipe::factory()->count($count)->create(['profession_id' => $profession->id]);
        }],
    ];
}

test('a database listing of fewer than five items is kept out of the index in both languages', function (string $frenchUrl, string $englishUrl, Closure $seed): void {
    $seed(ListingIndexability::MINIMUM_ITEMS - 1);

    foreach ([$frenchUrl, $englishUrl] as $url) {
        expect((string) $this->get($url)->assertOk()->getContent())->toContain(NOINDEX_ROBOTS_META);
    }
})->with(databaseListings());

test('a database listing of five items or more stays indexable in both languages', function (string $frenchUrl, string $englishUrl, Closure $seed): void {
    $seed(ListingIndexability::MINIMUM_ITEMS);

    foreach ([$frenchUrl, $englishUrl] as $url) {
        expect((string) $this->get($url)->assertOk()->getContent())->toContain(INDEXABLE_ROBOTS_META);
    }
})->with(databaseListings());

test('a section of the database stays indexable whatever its size', function (string $url): void {
    WowMount::factory()->create(['category' => 'Volantes']);

    expect((string) $this->get($url)->assertOk()->getContent())->toContain(INDEXABLE_ROBOTS_META);
})->with(['/base-de-donnees/montures', '/en/database/mounts', '/base-de-donnees/decorations', '/base-de-donnees/professions']);

function databaseSitemapLists(string $url): bool
{
    $location = rtrim((string) config('app.url'), '/').$url;

    return str_contains((string) test()->get('/sitemap-database.xml')->assertOk()->getContent(), '<loc>'.$location.'</loc>');
}

test('a database listing of fewer than five items is left out of the sitemap in both languages', function (string $frenchUrl, string $englishUrl, Closure $seed): void {
    archiveSuccessfulImport();
    $seed(ListingIndexability::MINIMUM_ITEMS - 1);

    expect(databaseSitemapLists($frenchUrl))->toBeFalse()
        ->and(databaseSitemapLists($englishUrl))->toBeFalse();
})->with(databaseListings());

test('a database listing of five items or more stays in the sitemap in both languages', function (string $frenchUrl, string $englishUrl, Closure $seed): void {
    archiveSuccessfulImport();
    $seed(ListingIndexability::MINIMUM_ITEMS);

    expect(databaseSitemapLists($frenchUrl))->toBeTrue()
        ->and(databaseSitemapLists($englishUrl))->toBeTrue();
})->with(databaseListings());
