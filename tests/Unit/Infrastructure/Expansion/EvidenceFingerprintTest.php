<?php

declare(strict_types=1);

use App\Infrastructure\Expansion\EvidenceFingerprint;

test('the fingerprint chains the files in the order of their path', function (): void {
    $fingerprint = EvidenceFingerprint::of(['blizzard/quest.csv' => 'quests', 'att/quest.csv' => 'att']);

    expect($fingerprint)->toBe(hash('sha256', 'attquests'))
        ->and(EvidenceFingerprint::of(['att/quest.csv' => 'att', 'blizzard/quest.csv' => 'quests']))->toBe($fingerprint);
});

test('another content gives another fingerprint', function (): void {
    expect(EvidenceFingerprint::of(['blizzard/quest.csv' => 'a']))->not->toBe(EvidenceFingerprint::of(['blizzard/quest.csv' => 'b']));
});
