<?php

declare(strict_types=1);

use App\Domain\ValueObjects\AttEvidence;
use App\Infrastructure\Expansion\AttEvidenceFile;
use App\Infrastructure\Expansion\Exceptions\UnreadableEvidenceException;

const ATT_PATH = 'database/data/expansion-evidence/att/quest.csv';

test('the snapshot is written in the order of the elements and reads back the same', function (): void {
    $contents = new AttEvidenceFile()->render([
        20 => new AttEvidence(null, ['Unsorted']),
        5 => new AttEvidence(40003, ['Zones', 'Holidays']),
    ]);

    expect($contents)->toBe("id,patch,filing\n5,40003,Holidays|Zones\n20,,Unsorted\n")
        ->and(new AttEvidenceFile()->render(new AttEvidenceFile()->parse($contents, ATT_PATH)))->toBe($contents);
});

test('a snapshot that breaks its format is refused by name', function (string $contents, string $reason): void {
    expect(fn (): array => new AttEvidenceFile()->parse($contents, ATT_PATH))->toThrow(function (UnreadableEvidenceException $unreadableEvidenceException) use ($reason): void {
        expect($unreadableEvidenceException->path)->toBe(ATT_PATH)
            ->and($unreadableEvidenceException->getMessage())->toContain($reason);
    });
})->with([
    'empty' => ['', 'empty'],
    'unexpected header' => ["id,filing,patch\n1,Zones,40003\n", 'header'],
    'missing column' => ["id,patch,filing\n1,40003\n", 'line 2'],
    'no filing' => ["id,patch,filing\n1,40003,\n", 'line 2'],
    'extra column' => ["id,patch,filing\n1,40003,Zones,x\n", 'line 2'],
    'patch written otherwise' => ["id,patch,filing\n1,040003,Zones\n", 'line 2'],
    'patch of no expansion' => ["id,patch,filing\n1,130000,Zones\n", 'line 2'],
    'filing out of order' => ["id,patch,filing\n1,40003,Zones|Holidays\n", 'line 2'],
]);
