<?php

declare(strict_types=1);

use App\Application\Expansion\ReclassificationAnnouncement;
use App\Models\ExpansionReclassification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->travelTo('2027-01-02 10:12:00');
    $this->reclassification = ExpansionReclassification::query()->create(['evidence_fingerprint' => str_repeat('0', 64), 'elements' => 1]);
});

test('the public pages announce the last reclassification in both languages', function (string $path): void {
    $this->get($path)->assertInertia(fn (Assert $assert): Assert => $assert->where('expansionNotice', ['id' => $this->reclassification->id]));
})->with(['/', '/en', '/faq', '/en/faq', '/base-de-donnees/quetes', '/administration-inconnue']);

test('the panel announces nothing to players', function (string $path): void {
    $this->withSession(adminSession())->get($path)
        ->assertOk()
        ->assertInertia(fn (Assert $assert): Assert => $assert->where('expansionNotice', null));
})->with(['/admin', '/admin/expansions']);

test('a dismissed notice is not rendered again, read from the cookie the browser wrote in clear', function (): void {
    $this->withUnencryptedCookie(ReclassificationAnnouncement::COOKIE, (string) $this->reclassification->id)
        ->get('/faq')
        ->assertInertia(fn (Assert $assert): Assert => $assert->where('expansionNotice', null)->where('hasReclassification', true));
});

test('the faq explains the change of the totals past the 14 days of the notice', function (): void {
    $this->travelTo('2027-02-20 10:12:00');

    $this->get('/faq')->assertInertia(fn (Assert $assert): Assert => $assert->where('expansionNotice', null)->where('hasReclassification', true));
});

test('an undone reclassification is neither announced nor explained', function (): void {
    ExpansionReclassification::query()->update(['undone_at' => now()]);

    $this->get('/faq')->assertInertia(fn (Assert $assert): Assert => $assert->where('expansionNotice', null)->where('hasReclassification', false));
});

test('the structured data of the faq says how the expansions are dated, right after the score', function (string $path, string $question, string $answer): void {
    ExpansionReclassification::query()->delete();

    $this->get($path)->assertInertia(function (Assert $assert) use ($question, $answer): void {
        $meta = $assert->toArray()['props']['meta'];
        $entry = json_decode((string) $meta['jsonLd'], true, flags: JSON_THROW_ON_ERROR)['mainEntity'][3];

        expect($entry['name'])->toBe($question)
            ->and($entry['acceptedAnswer']['text'])->toBe($answer);
    });
})->with([
    'french' => ['/faq', 'Comment sont datées les extensions ?', "Une quête ou un haut-fait est rangé dans l'extension qui l'a ajouté au jeu, et non dans celle de sa zone. Une recette suit son palier de métier. Un élément que rien ne permet de dater apparaît dans « Non classé » et compte dans les totaux."],
    'english' => ['/en/faq', 'How are expansions dated?', 'A quest or an achievement is listed under the expansion that added it to the game, not the expansion of its zone. A recipe follows its profession tier. An entry that nothing can date appears under “Uncategorized” and counts towards the totals.'],
]);
