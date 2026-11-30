<?php

declare(strict_types=1);

use App\Domain\Exceptions\ImplausibleCharacterException;
use App\Domain\Services\CharacterNamingRules;

beforeEach(function (): void {
    $this->rules = new CharacterNamingRules;
});

it('accepte un nom de 2 à 12 lettres, accents compris', function (string $realm, string $name): void {
    expect(fn () => $this->rules->assertPlausible($realm, $name))
        ->not->toThrow(ImplausibleCharacterException::class);
})->with([
    ['hyjal', 'thrall'],
    ['ravencrest', 'varimâ'],
    ['ravencrest', 'fîññ'],
    ['ravencrest', 'jåime'],
    ['tarren-mill', 'ab'],
    ['tarren-mill', 'abcdefghijkl'],
    ['conseil-des-ombres', 'Élune'],
    ['howling-fjord', 'гордунни'],
]);

it('refuse un nom trop court ou trop long', function (string $name): void {
    expect(fn () => $this->rules->assertPlausible('hyjal', $name))
        ->toThrow(ImplausibleCharacterException::class);
})->with(['', 'd', 'abcdefghijklm']);

it('refuse un nom qui contient autre chose que des lettres', function (string $name): void {
    expect(fn () => $this->rules->assertPlausible('hyjal', $name))
        ->toThrow(ImplausibleCharacterException::class);
})->with(['abc123', 'thr all', 'thrall.', "o'neil", 'thrall-x', '<script>']);

it('refuse un royaume hors lettres, chiffres et tirets', function (string $realm): void {
    expect(fn () => $this->rules->assertPlausible($realm, 'thrall'))
        ->toThrow(ImplausibleCharacterException::class);
})->with(['', 'tarren mill', 'tarren_mill', 'hyjal.', 'élune', '../hyjal']);

it("ignore la casse du royaume, que la page normalise avant l'appel", function (): void {
    expect(fn () => $this->rules->assertPlausible('Tarren-Mill', 'thrall'))
        ->not->toThrow(ImplausibleCharacterException::class);
});
