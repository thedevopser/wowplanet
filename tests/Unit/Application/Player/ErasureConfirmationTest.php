<?php

declare(strict_types=1);

use App\Application\Player\ErasureConfirmation;

test('the battle tag confirms, whatever its case and the spaces around it', function (string $typed): void {
    expect(ErasureConfirmation::for('Léa#2187', 'SUPPRIMER')->matches($typed))->toBeTrue();
})->with(['Léa#2187', 'LÉA#2187', "  léa#2187\t", "\u{00A0}Léa#2187"]);

test('anything else than the battle tag is refused', function (string $typed): void {
    expect(ErasureConfirmation::for('Léa#2187', 'SUPPRIMER')->matches($typed))->toBeFalse();
})->with(['', 'Léa', 'Léa #2187', 'Léa#21870', 'SUPPRIMER']);

test('a player without battle tag confirms with the fallback word', function (?string $battleTag): void {
    $confirmation = ErasureConfirmation::for($battleTag, 'DELETE');

    expect($confirmation->matches(' delete '))->toBeTrue()
        ->and($confirmation->matches(''))->toBeFalse();
})->with([null, '', '  ']);
