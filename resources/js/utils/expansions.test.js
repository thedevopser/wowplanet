import { describe, expect, it } from 'vitest';
import { UNCLASSIFIED_EXPANSION, compareLatestFirst, isOffered } from './expansions';

describe('compareLatestFirst', () => {
    it('puts the latest expansion first and the unclassified group last', () => {
        expect([0, UNCLASSIFIED_EXPANSION, 11, 3].toSorted(compareLatestFirst)).toEqual([11, 3, 0, UNCLASSIFIED_EXPANSION]);
    });
});

describe('isOffered', () => {
    const collections = { 99: { quests: { total: 2 }, achievements: { total: 0 } } };

    it('always offers an expansion, even empty', () => {
        expect(isOffered(3, {}, 'quests')).toBe(true);
    });

    it.each([['quests', true], ['achievements', false], ['recipes', false]])('reads the unclassified %s as offered: %s', (type, expected) => {
        expect(isOffered(UNCLASSIFIED_EXPANSION, collections, type)).toBe(expected);
    });
});
