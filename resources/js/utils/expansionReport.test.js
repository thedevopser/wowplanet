import { describe, it, expect } from 'vitest';
import { clientLabel, expansionLabel, isInvalidExpansion, originLabel, reportUrl, shareRoundedUp } from './expansionReport';

const NAMES = { 0: 'Classic', 3: 'Cataclysm', 99: 'Non classé' };

describe('shareRoundedUp', () => {
    it.each([
        [3520, 22148, '15,90 %'],
        [1, 1_000_000, '0,01 %'],
        [0, 22148, '0,00 %'],
        [22147, 22148, '100,00 %'],
        [1, 4, '25,00 %'],
        [0, 0, '0,00 %'],
    ])('never makes %i out of %i look smaller than it is', (part, total, expected) => {
        expect(shareRoundedUp(part, total)).toBe(expected);
    });
});

describe('expansionLabel', () => {
    it('names an expansion, the absence of one, and a value that does not exist', () => {
        expect(expansionLabel(0, NAMES)).toBe('Classic');
        expect(expansionLabel(99, NAMES)).toBe('Non classé');
        expect(expansionLabel(null, NAMES)).toBe('Sans extension');
        expect(expansionLabel(-3, NAMES)).toBe('Invalide (−3)');
        expect(expansionLabel(12, NAMES)).toBe('Invalide (12)');
    });

    it('tells an invalid value from an absent one', () => {
        expect(isInvalidExpansion(-3, NAMES)).toBe(true);
        expect(isInvalidExpansion(null, NAMES)).toBe(false);
        expect(isInvalidExpansion(0, NAMES)).toBe(false);
    });
});

describe('originLabel', () => {
    it('gives the client that proves the expansion, without its build', () => {
        expect(clientLabel('4.4.2.60895')).toBe('4.4.2');
        expect(originLabel({ source: 'blizzard', method: 'client', version: '10.0.0.46181' })).toBe('Blizzard · premier client 10.0.0');
    });

    it('says when nothing proves it, an undecided element included', () => {
        expect(originLabel({ source: 'none', method: null, version: null })).toBe('Aucune preuve');
        expect(originLabel({ source: 'none', method: 'undecided', version: '7.3.5.25848' })).toBe('Aucune preuve');
    });
});

describe('reportUrl', () => {
    it('carries only what differs from the default', () => {
        expect(reportUrl()).toBe('/admin/expansions');
        expect(reportUrl({ view: 'summary' })).toBe('/admin/expansions');
        expect(reportUrl({ view: 'changes', nature: 'moved', from: null, to: null, page: 1 })).toBe('/admin/expansions?view=changes');
        expect(reportUrl({ view: 'changes', nature: 'invalid', from: '-3', to: '11', page: 2 }))
            .toBe('/admin/expansions?view=changes&nature=invalid&from=-3&to=11&page=2');
        expect(reportUrl({ view: 'changes', from: '0', to: '0' })).toBe('/admin/expansions?view=changes&from=0&to=0');
    });
});
