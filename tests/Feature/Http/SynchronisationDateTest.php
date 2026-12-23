<?php

declare(strict_types=1);

use App\Models\ImportHistoryEntry;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

dataset('pages stamped with the synchronisation date', [
    'home' => ['/', 'HomePage'],
    'home in english' => ['/en', 'HomePage'],
    'database index' => ['/base-de-donnees', 'DatabaseIndexPage'],
    'mounts' => ['/base-de-donnees/montures', 'DatabaseMountsPage'],
    'achievements' => ['/base-de-donnees/hauts-faits', 'DatabaseAchievementsPage'],
    'quests' => ['/base-de-donnees/quetes', 'DatabaseQuestsPage'],
    'pets' => ['/base-de-donnees/mascottes', 'DatabasePetsPage'],
    'decors' => ['/base-de-donnees/decorations', 'DatabaseDecorsPage'],
    'wardrobe' => ['/base-de-donnees/garde-robe', 'DatabaseTransmogPage'],
    'professions' => ['/base-de-donnees/professions', 'DatabaseProfessionsPage'],
    'mounts in english' => ['/en/database/mounts', 'DatabaseMountsPage'],
]);

test('the page carries the end of the last successful import', function (string $path, string $component): void {
    archiveSuccessfulImport('2026-12-10 10:15:00');
    archiveSuccessfulImport('2026-11-20 08:45:00');
    ImportHistoryEntry::factory()->create(['status' => 'failed', 'finished_at' => '2026-12-15 09:00:00']);

    $this->get($path)
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->component($component)
            ->where('lastSyncedAt', '2026-12-10T10:15:00+00:00')
        );
})->with('pages stamped with the synchronisation date');

test('without a successful import the page carries no synchronisation date', function (string $path, string $component): void {
    ImportHistoryEntry::factory()->create(['status' => 'failed', 'finished_at' => '2026-12-15 09:00:00']);

    $this->get($path)
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->component($component)
            ->where('lastSyncedAt', null)
        );
})->with('pages stamped with the synchronisation date');

test('the synchronisation date is the last modification date of the database sitemap', function (): void {
    archiveSuccessfulImport('2026-12-10 23:45:00');

    $sitemap = (string) $this->get('/sitemap-database.xml')->getContent();
    preg_match('#<lastmod>([^<]+)</lastmod>#', $sitemap, $lastModified);

    $this->get('/base-de-donnees/montures')
        ->assertInertia(fn (Assert $assert): Assert => $assert
            ->where('lastSyncedAt', fn (string $syncedAt): bool => CarbonImmutable::parse($syncedAt)->equalTo(CarbonImmutable::parse($lastModified[1])))
        );
});
