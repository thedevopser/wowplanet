import { describe, it, expect } from 'vitest';
import { areCrowded, columnScale, spreadLabels } from './monthlyColumns';

describe('columnScale', () => {
    it.each([
        ['the good threshold when no value passes it', [2, null, 0], 12, 13.8, [0, 5, 10]],
        ['the highest value when it passes the threshold', [18, 3], 12, 20.7, [0, 10, 20]],
        ['the active accounts', [44, 53], 65, 74.75, [0, 20, 40, 60]],
        ['a hundred accounts and more', [230], 65, 264.5, [0, 100, 200]],
        ['a threshold of one', [0], 1, 1.15, [0, 1]],
    ])('grows from zero to %s, plus fifteen percent', (_, values, good, max, ticks) => {
        const scale = columnScale(values, good);

        expect(scale.max).toBeCloseTo(max);
        expect(scale.ticks).toEqual(ticks);
    });

    it('never draws more than four graduations, all of them whole', () => {
        for (let value = 1; value <= 2000; value += 1) {
            const { ticks } = columnScale([value], 1);

            expect(ticks.length).toBeLessThanOrEqual(4);
            expect(ticks.every(Number.isInteger)).toBe(true);
        }
    });
});

describe('areCrowded', () => {
    it.each([[[], false], [[5], false], [[2, 5], false], [[3, 5], true], [[0, 8, 9], true]])('tells whether %j sit less than three months apart', (positions, crowded) => {
        expect(areCrowded(positions)).toBe(crowded);
    });
});

describe('spreadLabels', () => {
    it('leaves alone the labels that have room', () => {
        expect(spreadLabels([180, 100, 40], 14)).toEqual([180, 100, 40]);
    });

    it('lifts a label that would sit on the one below, whatever their order', () => {
        expect(spreadLabels([162, 150, 168], 14)).toEqual([154, 140, 168]);
    });
});
