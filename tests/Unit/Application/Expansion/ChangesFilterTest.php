<?php

declare(strict_types=1);

use App\Application\Expansion\ChangesFilter;
use App\Domain\ValueObjects\ExpansionChange;

const CURRENT_VALUES = ['0', '3', '99', 'none', '-3'];

const PROPOSED_VALUES = ['0', '3', '99'];

function changesFilter(?string $nature = null, ?string $from = null, ?string $to = null): ChangesFilter
{
    return ChangesFilter::among(CURRENT_VALUES, PROPOSED_VALUES, $nature, $from, $to);
}

test('the moved elements are listed by default', function (): void {
    expect(changesFilter())
        ->nature->toBe(ExpansionChange::Moved)
        ->from->toBeNull()
        ->to->toBeNull();
});

test('the known values are kept', function (): void {
    expect(changesFilter('invalid', '-3', '99'))
        ->nature->toBe(ExpansionChange::Invalid)
        ->from->toBe('-3')
        ->to->toBe('99')
        ->and(changesFilter('unclassified', 'none', '0'))
        ->nature->toBe(ExpansionChange::Unclassified)
        ->from->toBe('none')
        ->to->toBe('0');
});

test('an unknown value is ignored', function (string $nature, string $from, string $to): void {
    expect(changesFilter($nature, $from, $to))
        ->nature->toBe(ExpansionChange::Moved)
        ->from->toBeNull()
        ->to->toBeNull();
})->with([
    'made up' => ['removed', '12', 'none'],
    'empty' => ['', '', ''],
    'a nature that is only counted' => ['unchanged', '03', '3.0'],
    'another one' => ['first_dated', ' 3', '-3'],
]);
