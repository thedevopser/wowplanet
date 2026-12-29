<?php

declare(strict_types=1);

use App\Application\Returns\ReturnsPeriod;

test('the period runs from the eleventh previous month to the current one', function (): void {
    expect(new ReturnsPeriod('2027-04-15')->months())->toBe([
        '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10',
        '2026-11', '2026-12', '2027-01', '2027-02', '2027-03', '2027-04',
    ]);
});

test('the months never skip a shorter one at the end of a long month', function (): void {
    expect(array_slice(new ReturnsPeriod('2027-03-31')->months(), -3))->toBe(['2027-01', '2027-02', '2027-03']);
});

test('the first day opens the oldest month', function (): void {
    expect(new ReturnsPeriod('2027-04-15')->firstDay())->toBe('2026-05-01');
});

test('a complete month closes its window on its last day, the current one today', function (string $month, string $start, string $end): void {
    $returnsPeriod = new ReturnsPeriod('2027-04-15');

    expect($returnsPeriod->windowStart($month))->toBe($start)
        ->and($returnsPeriod->windowEnd($month))->toBe($end);
})->with([
    'a month of 31 days' => ['2027-03', '2027-01-01', '2027-03-31'],
    'february' => ['2027-02', '2026-12-01', '2027-02-28'],
    'the current month' => ['2027-04', '2027-01-16', '2027-04-15'],
]);

test('a window opens before a month only when it starts ahead of its first day', function (string $month, bool $expected): void {
    expect(new ReturnsPeriod('2027-05-10')->windowOpensBefore($month, '2027-01'))->toBe($expected);
})->with([
    'started the month before' => ['2027-02', true],
    'started on its very first day' => ['2027-03', false],
    'started after it' => ['2027-04', false],
]);

test('a day that does not exist is refused', function (string $day): void {
    expect(fn (): ReturnsPeriod => new ReturnsPeriod($day))->toThrow(InvalidArgumentException::class);
})->with(['2027-02-30', '15/04/2027', '2027-4-5', '']);
