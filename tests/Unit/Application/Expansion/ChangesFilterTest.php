<?php

declare(strict_types=1);

use App\Application\Expansion\ChangesFilter;
use App\Application\Expansion\ListedNature;
use App\Domain\ValueObjects\ClassifiedType;

const CURRENT_VALUES = ['0', '3', '99', 'none', '-3'];

const PROPOSED_VALUES = ['0', '3', '99'];

function changesFilter(?string $nature = null, ?string $from = null, ?string $to = null, ?string $type = null): ChangesFilter
{
    return ChangesFilter::among(CURRENT_VALUES, PROPOSED_VALUES, $type, $nature, $from, $to);
}

test('the moved elements are listed by default', function (): void {
    expect(changesFilter())
        ->type->toBeNull()
        ->nature->toBe(ListedNature::Moved)
        ->from->toBeNull()
        ->to->toBeNull();
});

test('the known values are kept', function (): void {
    expect(changesFilter('invalid', '-3', '99'))
        ->nature->toBe(ListedNature::Invalid)
        ->from->toBe('-3')
        ->to->toBe('99')
        ->and(changesFilter('unclassified', 'none', '0'))
        ->nature->toBe(ListedNature::Unclassified)
        ->from->toBe('none')
        ->to->toBe('0');
});

test('an unknown value is ignored', function (string $nature, string $from, string $to): void {
    expect(changesFilter($nature, $from, $to))
        ->nature->toBe(ListedNature::Moved)
        ->from->toBeNull()
        ->to->toBeNull();
})->with([
    'made up' => ['removed', '12', 'none'],
    'empty' => ['', '', ''],
    'a nature that is only counted' => ['unchanged', '03', '3.0'],
    'another one' => ['first_dated', ' 3', '-3'],
]);

test('a type is kept when it exists', function (): void {
    expect(changesFilter(type: 'mount')->type)->toBe(ClassifiedType::Mount)
        ->and(changesFilter(type: 'decor')->type)->toBeNull()
        ->and(changesFilter(type: '')->type)->toBeNull();
});

test('what arrived outside its tier can only be a recipe', function (?string $type): void {
    expect(changesFilter('off_tier', '0', '3', $type))
        ->nature->toBe(ListedNature::OffTier)
        ->type->toBe(ClassifiedType::Recipe)
        ->from->toBe('0')
        ->to->toBe('3');
})->with([null, 'recipe', 'quest']);
