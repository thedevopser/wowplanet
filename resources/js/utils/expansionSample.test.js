import { describe, it, expect } from 'vitest';
import { RIGHT, WRONG, answerKey, sampleReport, sampleTally, sampleVerdict } from './expansionSample';

const NAMES = { 0: 'Classic', 9: 'Dragonflight' };
const TYPES = ['quest', 'achievement', 'appearance', 'mount', 'pet', 'recipe'];
const items = TYPES.flatMap((type) => Array.from({ length: 10 }, (_, index) => ({ type, id: index + 1, name: `${type} ${index + 1}`, proposed: 9 })));

const answered = (checked, wrong) => Object.fromEntries(items.slice(0, checked).map((item, index) => [answerKey(item), index < wrong ? WRONG : RIGHT]));
const verdict = (checked, wrong) => sampleVerdict(sampleTally(items, answered(checked, wrong)));

describe('sampleTally', () => {
    it('counts what is checked, right and wrong', () => {
        expect(sampleTally(items, answered(12, 2))).toEqual({ total: 60, checked: 12, right: 10, wrong: 2 });
        expect(sampleTally(items, {})).toEqual({ total: 60, checked: 0, right: 0, wrong: 0 });
    });

    it('ignores the answer to an element that is not in the sample', () => {
        expect(sampleTally(items, { 'quest:999': WRONG }).checked).toBe(0);
    });

    it('tells two types that share an identifier', () => {
        expect(sampleTally(items, { [answerKey({ type: 'mount', id: 1 })]: RIGHT }).checked).toBe(1);
    });
});

describe('sampleVerdict', () => {
    it.each([
        [10, 3, 'Arrêt : plus de 2 erreurs', 'stop'],
        [60, 3, 'Arrêt : plus de 2 erreurs', 'stop'],
        [60, 2, 'Seuil tenu', 'held'],
        [60, 0, 'Seuil tenu', 'held'],
        [59, 0, '1 à contrôler', 'pending'],
        [10, 2, '50 à contrôler', 'pending'],
        [0, 0, '60 à contrôler', 'pending'],
    ])('after %i answers and %i errors, says « %s »', (checked, wrong, label, state) => {
        expect(verdict(checked, wrong)).toEqual({ label, state });
    });
});

describe('sampleReport', () => {
    const report = { createdAt: '2026-12-27T18:40:00', fingerprint: '3f9a21c8' };

    it('gives the report, the counts, the verdict and the errors', () => {
        const sample = items.map((item) => (item.type === 'achievement' && item.id === 1 ? { ...item, id: 18829, name: 'Journal de botaniste : éléments surchargés' } : item));
        const answers = Object.fromEntries(sample.map((item) => [answerKey(item), item.id === 18829 ? WRONG : RIGHT]));

        expect(sampleReport({ report, items: sample, answers, names: NAMES })).toBe([
            'Contrôle de l’échantillon, rapport du 27/12/2026 à 18:40, preuves 3f9a21c8',
            '60 contrôlés sur 60 : 59 justes, 1 erreur. Seuil tenu.',
            'Quêtes 10/10, Hauts faits 9/10, Garde-robe 10/10, Montures 10/10, Mascottes 10/10, Recettes 10/10',
            'Erreurs :',
            '- Haut fait 18829, Journal de botaniste : éléments surchargés, proposé Dragonflight',
        ].join('\n'));
    });

    it('can be copied before the end, and names no error when there is none', () => {
        expect(sampleReport({ report, items, answers: answered(1, 0), names: NAMES }).split('\n').slice(1)).toEqual([
            '1 contrôlé sur 60 : 1 juste, 0 erreur. 59 à contrôler.',
            'Quêtes 1/10, Hauts faits 0/10, Garde-robe 0/10, Montures 0/10, Mascottes 0/10, Recettes 0/10',
        ]);
    });
});
