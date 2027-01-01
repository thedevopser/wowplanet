<?php

declare(strict_types=1);

use App\Domain\ValueObjects\BlizzardEvidence;
use App\Domain\ValueObjects\ClientVersion;
use App\Domain\ValueObjects\EvidenceMethod;
use App\Infrastructure\Expansion\BlizzardEvidenceFile;
use App\Infrastructure\Expansion\Exceptions\UnreadableEvidenceException;

const EVIDENCE_PATH = 'database/data/expansion-evidence/blizzard/quest.csv';

/**
 * @return array<int, BlizzardEvidence>
 */
function parsedEvidence(string $contents): array
{
    return new BlizzardEvidenceFile()->parse($contents, EVIDENCE_PATH);
}

test('evidence is written in the order of the identifiers and reads back the same', function (): void {
    $contents = new BlizzardEvidenceFile()->render([
        30000 => BlizzardEvidence::undecided(new ClientVersion('7.3.5.25848')),
        25205 => BlizzardEvidence::firstClient(new ClientVersion('4.4.2.60895')),
    ]);

    expect($contents)->toBe("id,expansion,method,version\n25205,3,client,4.4.2.60895\n30000,,undecided,7.3.5.25848\n");

    $evidence = parsedEvidence($contents);

    expect(array_keys($evidence))->toBe([25205, 30000])
        ->and($evidence[25205]->expansion?->value)->toBe(3)
        ->and($evidence[25205]->version->value)->toBe('4.4.2.60895')
        ->and($evidence[30000]->method)->toBe(EvidenceMethod::Undecided)
        ->and($evidence[30000]->expansion)->toBeNull();
});

test('each method reads back with the expansion it proves', function (string $line, ?int $expansion): void {
    $contents = "id,expansion,method,version\n".$line."\n";
    $evidence = parsedEvidence($contents);

    expect($evidence[7]->expansion?->value)->toBe($expansion)
        ->and(new BlizzardEvidenceFile()->render($evidence))->toBe($contents);
})->with([
    'client' => ['7,8,client,9.0.1.35917', 8],
    'spell' => ['7,0,spell,1.14.4.51829', 0],
    'item' => ['7,1,item,2.5.6.71321', 1],
    'item expansion' => ['7,6,item_expansion,12.1.7.71586', 6],
    'category' => ['7,5,category,12.1.7.71586', 5],
    'undecided' => ['7,,undecided,7.3.5.25848', null],
    'silent category' => ['7,,silent_category,12.1.7.71586', null],
]);

test('a file that breaks its format is refused by name', function (string $contents, string $reason): void {
    expect(fn (): array => parsedEvidence($contents))->toThrow(function (UnreadableEvidenceException $unreadableEvidenceException) use ($reason): void {
        expect($unreadableEvidenceException->path)->toBe(EVIDENCE_PATH)
            ->and($unreadableEvidenceException->getMessage())->toContain(EVIDENCE_PATH, $reason);
    });
})->with([
    'empty' => ['', 'empty'],
    'header alone' => ["id,expansion,method,version\n", 'empty'],
    'unexpected header' => ["id,expansion,version,method\n1,3,4.4.2.60895,client\n", 'header'],
    'missing column' => ["id,expansion,method,version\n1,3,client\n", 'line 2'],
    'extra column' => ["id,expansion,method,version\n1,3,client,4.4.2.60895,1\n", 'line 2'],
    'blank line' => ["id,expansion,method,version\n1,3,client,4.4.2.60895\n\n2,3,client,4.4.2.60895\n", 'line 3'],
    'identifier that is no number' => ["id,expansion,method,version\n1.5,3,client,4.4.2.60895\n", 'line 2'],
    'negative identifier' => ["id,expansion,method,version\n-1,3,client,4.4.2.60895\n", 'line 2'],
    'expansion out of range' => ["id,expansion,method,version\n1,3,client,4.4.2.60895\n2,12,client,4.4.2.60895\n", 'line 3'],
    'expansion written otherwise' => ["id,expansion,method,version\n1,03,client,4.4.2.60895\n", 'line 2'],
    'expansion of another client' => ["id,expansion,method,version\n1,4,client,4.4.2.60895\n", 'line 2'],
    'expansion missing' => ["id,expansion,method,version\n1,,client,4.4.2.60895\n", 'line 2'],
    'expansion on an undecided line' => ["id,expansion,method,version\n1,6,undecided,7.3.5.25848\n", 'line 2'],
    'expansion on a silent category' => ["id,expansion,method,version\n1,6,silent_category,12.1.7.71586\n", 'line 2'],
    'unknown method' => ["id,expansion,method,version\n1,3,guess,4.4.2.60895\n", 'line 2'],
    'expansion of another client by spell' => ["id,expansion,method,version\n1,4,spell,4.4.2.60895\n", 'line 2'],
    'declared outside Draenor and Legion' => ["id,expansion,method,version\n1,7,category,12.1.7.71586\n", 'line 2'],
    'declared without an expansion' => ["id,expansion,method,version\n1,,item_expansion,12.1.7.71586\n", 'line 2'],
    'declared expansion written otherwise' => ["id,expansion,method,version\n1,06,item_expansion,12.1.7.71586\n", 'line 2'],
    'incomplete version' => ["id,expansion,method,version\n1,3,client,4.4.2\n", 'line 2'],
    'identifier twice' => ["id,expansion,method,version\n1,3,client,4.4.2.60895\n1,2,client,3.4.5.63697\n", 'line 3'],
    'identifiers out of order' => ["id,expansion,method,version\n2,3,client,4.4.2.60895\n1,3,client,4.4.2.60895\n", 'line 3'],
    'cut before its last line break' => ["id,expansion,method,version\n1,3,client,4.4.2.60895\n2,3,client,4.4.2.60895", 'line break'],
]);
