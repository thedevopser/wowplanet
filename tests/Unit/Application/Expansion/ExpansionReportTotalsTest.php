<?php

declare(strict_types=1);

use App\Application\Expansion\ExpansionReportTotals;
use App\Application\Expansion\ReportCount;
use App\Domain\ValueObjects\ClassifiedType;
use App\Domain\ValueObjects\EvidenceSource;

function questCount(?int $current, int $proposed, int $elements): ReportCount
{
    return new ReportCount(
        ClassifiedType::Quest,
        $current,
        $proposed,
        $proposed === 99 ? EvidenceSource::None : EvidenceSource::Blizzard,
        $elements,
    );
}

function typedCount(ClassifiedType $classifiedType, ?int $current, int $proposed, int $elements, EvidenceSource $evidenceSource = EvidenceSource::Blizzard): ReportCount
{
    return new ReportCount($classifiedType, $current, $proposed, $evidenceSource, $elements);
}

function reportTotals(): ExpansionReportTotals
{
    return new ExpansionReportTotals([
        questCount(0, 0, 100),
        questCount(3, 3, 20),
        questCount(0, 3, 40),
        questCount(10, 11, 5),
        questCount(99, 5, 7),
        questCount(null, 6, 2),
        questCount(4, 99, 9),
        questCount(null, 99, 1),
        questCount(-3, 11, 3),
        questCount(-3, 99, 4),
    ]);
}

test('the natures of a type add up to its active elements', function (): void {
    expect(reportTotals()->byType())->toBe([[
        'type' => 'quest',
        'active' => 191,
        'unchanged' => 120,
        'moved' => 45,
        'firstDated' => 9,
        'unclassified' => 10,
        'invalid' => 7,
        'changed' => 71,
        'proposedUnclassified' => 14,
    ]]);
});

test('the types come in the order of the report, and add up to the whole base', function (): void {
    $totals = new ExpansionReportTotals([
        typedCount(ClassifiedType::Recipe, 0, 0, 11, EvidenceSource::Tier),
        typedCount(ClassifiedType::Recipe, 0, 99, 1, EvidenceSource::None),
        typedCount(ClassifiedType::Mount, null, 2, 5),
        questCount(0, 3, 4),
        questCount(-3, 11, 2),
    ]);

    expect(array_column($totals->byType(), 'type'))->toBe(['quest', 'mount', 'recipe'])
        ->and(array_column($totals->byType(), 'active'))->toBe([6, 5, 12])
        ->and($totals->byType())->toBeList()
        ->and($totals->whole())->toBe([
            'active' => 23,
            'unchanged' => 11,
            'moved' => 4,
            'firstDated' => 5,
            'unclassified' => 1,
            'invalid' => 2,
            'changed' => 12,
            'proposedUnclassified' => 1,
        ]);
});

test('only an element whose expansion would differ counts as changed', function (): void {
    $totals = new ExpansionReportTotals([
        questCount(0, 0, 100),
        questCount(99, 99, 24),
        questCount(0, 3, 1),
        questCount(99, 3, 2),
        questCount(-3, 11, 4),
        questCount(5, 99, 8),
        typedCount(ClassifiedType::Mount, null, 99, 16),
    ]);

    expect($totals->whole()['changed'])->toBe(31)
        ->and(array_column($totals->byType(), 'changed', 'type'))->toBe(['quest' => 15, 'mount' => 16]);
});

test('a report made before a type existed says which ones it lacks', function (): void {
    expect(new ExpansionReportTotals([questCount(0, 0, 1)])->missingTypes())->toBe(['achievement', 'appearance', 'mount', 'pet', 'recipe'])
        ->and(new ExpansionReportTotals(array_map(
            fn (ClassifiedType $classifiedType): ReportCount => typedCount($classifiedType, null, 0, 1),
            ClassifiedType::cases(),
        ))->missingTypes())->toBe([]);
});

test('the totals of a type leave the others out', function (): void {
    $totals = new ExpansionReportTotals([questCount(0, 3, 4), typedCount(ClassifiedType::Mount, null, 3, 5)])->ofType(ClassifiedType::Mount);

    expect($totals->byExpansion()[3])->toBe(['expansion' => 3, 'before' => 0, 'after' => 5])
        ->and($totals->byExpansion()[12])->toBe(['expansion' => null, 'before' => 5, 'after' => 0])
        ->and($totals->whole()['active'])->toBe(5);
});

test('two types that share a move are never counted as one', function (): void {
    expect(new ExpansionReportTotals([
        typedCount(ClassifiedType::Recipe, 0, 3, 4),
        typedCount(ClassifiedType::Achievement, 0, 3, 4),
        questCount(0, 3, 9),
        questCount(1, 3, 4),
    ])->largestMoves())->toBe([
        ['type' => 'quest', 'from' => 0, 'to' => 3, 'elements' => 9],
        ['type' => 'quest', 'from' => 1, 'to' => 3, 'elements' => 4],
        ['type' => 'achievement', 'from' => 0, 'to' => 3, 'elements' => 4],
        ['type' => 'recipe', 'from' => 0, 'to' => 3, 'elements' => 4],
    ]);
});

test('every expansion is counted before and after, the other rows only when they hold something', function (): void {
    expect(reportTotals()->byExpansion())->toBe([
        ['expansion' => 0, 'before' => 140, 'after' => 100],
        ['expansion' => 1, 'before' => 0, 'after' => 0],
        ['expansion' => 2, 'before' => 0, 'after' => 0],
        ['expansion' => 3, 'before' => 20, 'after' => 60],
        ['expansion' => 4, 'before' => 9, 'after' => 0],
        ['expansion' => 5, 'before' => 0, 'after' => 7],
        ['expansion' => 6, 'before' => 0, 'after' => 2],
        ['expansion' => 7, 'before' => 0, 'after' => 0],
        ['expansion' => 8, 'before' => 0, 'after' => 0],
        ['expansion' => 9, 'before' => 0, 'after' => 0],
        ['expansion' => 10, 'before' => 5, 'after' => 0],
        ['expansion' => 11, 'before' => 0, 'after' => 8],
        ['expansion' => 99, 'before' => 7, 'after' => 14],
        ['expansion' => null, 'before' => 3, 'after' => 0],
        ['expansion' => -3, 'before' => 7, 'after' => 0],
    ]);
    expect(new ExpansionReportTotals([questCount(0, 0, 1)])->byExpansion())->toHaveCount(12);
});

test('the invalid expansions come last, in order', function (): void {
    $rows = new ExpansionReportTotals([questCount(14, 0, 1), questCount(-3, 0, 1)])->byExpansion();

    expect(array_column(array_slice($rows, 12), 'expansion'))->toBe([-3, 14]);
});

test('the largest moves come first, six at most, and only moves', function (): void {
    $totals = new ExpansionReportTotals([
        questCount(0, 0, 900),
        questCount(-3, 11, 800),
        questCount(99, 5, 700),
        questCount(0, 1, 10),
        questCount(5, 6, 30),
        questCount(0, 3, 30),
        questCount(0, 2, 30),
        questCount(1, 2, 60),
        questCount(2, 3, 50),
        questCount(3, 4, 40),
    ]);

    expect($totals->largestMoves())->toBe([
        ['type' => 'quest', 'from' => 1, 'to' => 2, 'elements' => 60],
        ['type' => 'quest', 'from' => 2, 'to' => 3, 'elements' => 50],
        ['type' => 'quest', 'from' => 3, 'to' => 4, 'elements' => 40],
        ['type' => 'quest', 'from' => 0, 'to' => 2, 'elements' => 30],
        ['type' => 'quest', 'from' => 0, 'to' => 3, 'elements' => 30],
        ['type' => 'quest', 'from' => 5, 'to' => 6, 'elements' => 30],
    ]);
});

test('moves of the same size go by their expansions, whatever the order of the counts', function (): void {
    $counts = [questCount(5, 1, 3), questCount(0, 4, 3), questCount(2, 1, 3), questCount(0, 2, 3)];
    $sorted = [[0, 2], [0, 4], [2, 1], [5, 1]];
    $pairs = fn (array $counts): array => array_map(fn (array $move): array => [$move['from'], $move['to']], new ExpansionReportTotals($counts)->largestMoves());

    expect($pairs($counts))->toBe($sorted)
        ->and($pairs(array_reverse($counts)))->toBe($sorted);
});

test('a move counts all its sources together', function (): void {
    $totals = new ExpansionReportTotals([
        questCount(0, 3, 4),
        new ReportCount(ClassifiedType::Quest, 0, 3, EvidenceSource::Att, 2),
    ]);

    expect($totals->largestMoves())->toBe([['type' => 'quest', 'from' => 0, 'to' => 3, 'elements' => 6]]);
});

test('two opposite moves are never counted as one', function (): void {
    expect(new ExpansionReportTotals([questCount(1, 11, 5), questCount(11, 1, 4)])->largestMoves())->toBe([
        ['type' => 'quest', 'from' => 1, 'to' => 11, 'elements' => 5],
        ['type' => 'quest', 'from' => 11, 'to' => 1, 'elements' => 4],
    ]);
});

test('each listed nature gives its number of elements, even when it is empty', function (): void {
    expect(reportTotals()->listedNatures())->toBe(['moved' => 45, 'invalid' => 7, 'unclassified' => 10])
        ->and(new ExpansionReportTotals([])->listedNatures())->toBe(['moved' => 0, 'invalid' => 0, 'unclassified' => 0]);
});
