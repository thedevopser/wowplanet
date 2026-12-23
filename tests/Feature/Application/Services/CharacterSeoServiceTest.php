<?php

declare(strict_types=1);

use App\Application\DTOs\CharacterProfileDTO;
use App\Application\Import\NoSuccessfulImportException;
use App\Application\Services\CharacterSeoService;
use App\Domain\ValueObjects\ScoreWeights;
use App\Infrastructure\Blizzard\BlizzardApiClient;
use App\Models\WowAchievement;
use App\Models\WowMount;
use App\Models\WowPet;
use App\Models\WowQuest;
use Illuminate\Support\Facades\Cache;

function makeProfileDTO(array $overrides = []): CharacterProfileDTO
{
    return new CharacterProfileDTO(
        name: $overrides['name'] ?? 'Thrall',
        realm: $overrides['realm'] ?? 'Hyjal',
        race: $overrides['race'] ?? 'Orc',
        class: $overrides['class'] ?? 'Chaman',
        classId: 7,
        level: $overrides['level'] ?? 80,
        ilvl: $overrides['ilvl'] ?? 620,
        faction: $overrides['faction'] ?? 'Horde',
        avatarUrl: $overrides['avatarUrl'] ?? 'https://example.com/avatar.jpg',
        classIconUrl: 'https://example.com/class.jpg',
        collections: [],
        mountsCount: 0,
        petsCount: 0,
    );
}

test('get home meta returns correct structure', function (): void {
    $this->mock(BlizzardApiClient::class);

    $characterSeoService = resolve(CharacterSeoService::class);
    $meta = $characterSeoService->getHomeMeta();

    expect($meta)->toHaveKey('title')
        ->toHaveKey('description')
        ->toHaveKey('ogTitle')
        ->toHaveKey('ogImage')
        ->toHaveKey('canonicalUrl')
        ->toHaveKey('jsonLd')
        ->and((string) $meta['title'])->toContain('WowPlanet');
});

test('build character meta returns structure from profile', function (): void {
    $characterSeoService = resolve(CharacterSeoService::class);

    $meta = $characterSeoService->buildCharacterMeta(makeProfileDTO(), 'hyjal', 'thrall');

    expect((string) $meta['title'])->toContain('Thrall')
        ->and($meta['ogType'])->toBe('profile')
        ->and($meta['jsonLd'])->not->toBeNull()
        ->and((string) $meta['ogImage'])->toContain('avatar.jpg')
        ->and((string) $meta['canonicalUrl'])->toContain('/character/hyjal/thrall');
});

test('build not found character meta returns null jsonLd', function (): void {
    $characterSeoService = resolve(CharacterSeoService::class);

    $meta = $characterSeoService->buildNotFoundCharacterMeta('hyjal', 'unknown');

    expect((string) $meta['title'])->toContain('Unknown')
        ->and($meta['ogType'])->toBe('profile')
        ->and($meta['jsonLd'])->toBeNull();
});

test('generate sitemap index returns valid xml', function (): void {
    $this->mock(BlizzardApiClient::class);

    Cache::flush();
    archiveSuccessfulImport();
    $characterSeoService = resolve(CharacterSeoService::class);
    $xml = $characterSeoService->generateSitemapIndex();

    expect($xml)->toStartWith('<?xml')
        ->toContain('sitemapindex')
        ->toContain('sitemap-pages.xml')
        ->not->toContain('sitemap-characters.xml');

    $parsed = simplexml_load_string($xml);
    expect($parsed)->not->toBeFalse('Sitemap index XML should be parseable');
});

test('the pages sitemap announces neither priority nor change frequency nor the image, video and news namespaces', function (): void {
    archiveSuccessfulImport();

    $xml = resolve(CharacterSeoService::class)->generatePagesSitemap();

    expect($xml)->not->toContain('<priority>')
        ->not->toContain('<changefreq>')
        ->not->toContain('xmlns:image')
        ->not->toContain('xmlns:video')
        ->not->toContain('xmlns:news');
});

test('the pages sitemap keeps the same dates from one generation to the next', function (): void {
    archiveSuccessfulImport();
    $this->travelTo('2026-12-23 08:00:00');
    $first = resolve(CharacterSeoService::class)->generatePagesSitemap();
    Cache::flush();
    $this->travelTo('2026-12-23 21:00:00');

    expect(resolve(CharacterSeoService::class)->generatePagesSitemap())->toBe($first);
});

test('neither the pages sitemap nor the index is generated before any import has completed', function (string $method): void {
    resolve(CharacterSeoService::class)->{$method}();
})->with(['generatePagesSitemap', 'generateSitemapIndex'])->throws(NoSuccessfulImportException::class);

/**
 * @return list<string>
 */
function faqAnswers(): array
{
    /** @var array{mainEntity: list<array{acceptedAnswer: array{text: string}}>} $faq */
    $faq = json_decode((string) resolve(CharacterSeoService::class)->getStaticPageMeta('faq')['jsonLd'], true, flags: JSON_THROW_ON_ERROR);

    return array_map(static fn (array $question): string => $question['acceptedAnswer']['text'], $faq['mainEntity']);
}

test('the structured faq announces the database counts', function (): void {
    WowMount::factory()->count(3)->create(['is_active' => true]);
    WowMount::factory()->create(['is_active' => false]);
    WowAchievement::factory()->count(2)->create(['is_active' => true]);
    WowQuest::factory()->count(4)->create(['is_active' => true]);
    WowPet::factory()->count(5)->create(['is_active' => true]);

    expect(faqAnswers()[0])->toContain('3 montures')
        ->toContain('2 hauts-faits')
        ->toContain('4 quêtes')
        ->toContain('5 mascottes');
});

test('the structured faq counts and names the dimensions of the score from its weights', function (): void {
    app()->setLocale('en');

    expect(faqAnswers()[2])->toContain(count(ScoreWeights::WEIGHTS).' dimensions')
        ->toContain('quests, achievements, reputations, raids, mounts, appearances, pets, decor, professions');
});

test('build character meta tracks visit', function (): void {
    $characterSeoService = resolve(CharacterSeoService::class);

    $characterSeoService->buildCharacterMeta(makeProfileDTO(), 'hyjal', 'thrall');

    $this->assertDatabaseHas('character_visits', [
        'realm_slug' => 'hyjal',
        'character_name' => 'thrall',
    ]);
});
