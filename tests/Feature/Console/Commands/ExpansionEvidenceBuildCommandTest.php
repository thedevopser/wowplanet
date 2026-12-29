<?php

declare(strict_types=1);

use App\Infrastructure\Expansion\ExpansionEvidenceStore;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

const PINNED_CLIENTS = [
    '7.3.5.25848' => [1, 2, 3],
    '8.0.1.26926' => [1, 2, 3],
    '9.0.1.35917' => [1, 2, 3, 4],
    '1.14.4.51829' => [1],
    '2.5.6.71321' => [1],
    '3.4.5.63697' => [1],
    '4.4.2.60895' => [1, 2],
];

const BUILT_EVIDENCE = "id,expansion,method,version\n1,0,client,1.14.4.51829\n2,3,client,4.4.2.60895\n3,,undecided,7.3.5.25848\n4,8,client,9.0.1.35917\n";

beforeEach(function (): void {
    $this->evidenceDirectory = useTestExpansionEvidence();
    file_put_contents($this->evidenceDirectory.'/manifest.json', json_encode([
        'retail' => ['7.3.5.25848', '8.0.1.26926', '9.0.1.35917'],
        'classic' => ['1.14.4.51829', '2.5.6.71321', '3.4.5.63697', '4.4.2.60895'],
    ]));
});

afterEach(function (): void {
    removeDirectory($this->evidenceDirectory);
});

/**
 * @param  array<string, array{string, int}>  $answers  Body and status by client version
 */
function fakeClientArchives(array $answers = []): void
{
    Http::fake(['wago.tools/db2/QuestV2/csv*' => function (Request $request) use ($answers) {
        $version = (string) $request['build'];
        [$body, $status] = $answers[$version] ?? ["ID,UniqueBitFlag\n".implode('', array_map(fn (int $id): string => $id.",0\n", PINNED_CLIENTS[$version])), 200];

        return Http::response($body, $status);
    }]);
}

test('the evidence of the quests is dated by the pinned clients', function (): void {
    fakeClientArchives();

    $this->artisan('app:expansion-evidence-build')->assertSuccessful();

    expect(file_get_contents($this->evidenceDirectory.'/blizzard/quest.csv'))->toBe(BUILT_EVIDENCE);
});

test('building twice from the same clients gives the same file, without reading the database', function (): void {
    fakeClientArchives();
    DB::connection()->beforeExecuting(function (string $query): void {
        throw new LogicException('Unexpected query: '.$query);
    });

    $this->artisan('app:expansion-evidence-build')->assertSuccessful();
    $first = file_get_contents($this->evidenceDirectory.'/blizzard/quest.csv');
    $this->artisan('app:expansion-evidence-build')->assertSuccessful();

    expect(file_get_contents($this->evidenceDirectory.'/blizzard/quest.csv'))->toBe($first);
});

test('a past client is asked by its version alone, a product would answer with the live one', function (): void {
    fakeClientArchives();

    $this->artisan('app:expansion-evidence-build')->assertSuccessful();

    $queries = Http::recorded()->map(fn (array $exchange): array => $exchange[0]->data())->all();

    expect($queries)->toBe(array_map(fn (string $version): array => ['build' => $version], array_keys(PINNED_CLIENTS)));
});

test('a client that cannot be read stops the build and leaves the evidence as it was', function (string $body, int $status): void {
    file_put_contents($this->evidenceDirectory.'/blizzard/quest.csv', BUILT_EVIDENCE);
    fakeClientArchives(['4.4.2.60895' => [$body, $status]]);

    $this->artisan('app:expansion-evidence-build')->assertFailed();

    expect(file_get_contents($this->evidenceDirectory.'/blizzard/quest.csv'))->toBe(BUILT_EVIDENCE)
        ->and(scandir($this->evidenceDirectory.'/blizzard'))->toBe(['.', '..', 'quest.csv']);
})->with([
    'server error' => ['', 500],
    'unknown version' => ['Invalid build', 400],
    'partial content' => ["ID,UniqueBitFlag\n2,0\n", 206],
    'empty body' => ['', 200],
    'page instead of a table' => ["<html>\n</html>", 200],
]);

test('a manifest that skips an expansion or cannot be read stops the build', function (?string $manifest): void {
    fakeClientArchives();
    $path = $this->evidenceDirectory.'/manifest.json';
    $manifest === null ? File::delete($path) : file_put_contents($path, $manifest);

    $this->artisan('app:expansion-evidence-build')->assertFailed();

    expect(is_file($this->evidenceDirectory.'/blizzard/quest.csv'))->toBeFalse();
})->with([
    'missing' => [null],
    'no list' => ['{}'],
    'an expansion skipped' => ['{"retail":["7.3.5.25848","9.0.1.35917"],"classic":["1.14.4.51829"]}'],
]);

test('the evidence of the repository is complete and readable', function (): void {
    $store = new ExpansionEvidenceStore;
    $evidence = $store->load();

    expect($store->manifest()->retail)->toHaveCount(12)
        ->and($store->manifest()->classic)->toHaveCount(5)
        ->and($evidence->quests)->not->toBeEmpty()
        ->and($evidence->fingerprint)->toHaveLength(64);
});
