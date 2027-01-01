import { describe, expect, it } from 'vitest';
import { isSearchable, recordedOrigin } from './expansionOrigin';

const NAMES = { 0: 'Classic', 5: 'Warlords of Draenor', 8: 'Shadowlands', 99: 'Non classé' };

const origin = (overrides = {}) => ({ source: 'none', method: null, version: null, patch: null, tierId: null, arrival: null, ...overrides });
const quest = (recorded) => ({ type: 'quest', profession: null, origin: recorded });
const recipe = (recorded) => ({ type: 'recipe', profession: 'Travail du cuir', origin: recorded });

describe('recordedOrigin', () => {
    it.each([
        ['nothing recorded', quest(null), ['Non enregistrée']],
        ['the first client', quest(origin({ source: 'blizzard', method: 'client', version: '4.4.2.60895' })), ['Blizzard · premier client 4.4.2']],
        ['a patch of ATT', quest(origin({ source: 'att', method: 'oldest_patch', patch: 40003 })), ['ATT · patch 4.0.3']],
        [
            'the order of the identifiers',
            { type: 'achievement', profession: null, origin: origin({ source: 'identifier_order', method: 'silent_category', version: '12.1.7.71586' }) },
            ['Ordre des identifiants · catégorie lue dans le client 12.1.7'],
        ],
        ['no evidence', quest(origin()), ['Aucune preuve']],
        [
            'a tier and an arrival dated by Blizzard',
            recipe(origin({ source: 'tier', method: 'spell', version: '1.14.4.51829', tierId: 2532, arrival: 0 })),
            ['Palier de métier n° 2532 · Travail du cuir', 'Arrivée en Classic · Blizzard · sort, client 1.14.4'],
        ],
        [
            'a tier and an arrival dated by ATT',
            recipe(origin({ source: 'tier', method: 'oldest_patch', patch: 90001, tierId: 2532, arrival: 8 })),
            ['Palier de métier n° 2532 · Travail du cuir', 'Arrivée en Shadowlands · ATT · patch 9.0.1'],
        ],
        ['a tier without arrival', recipe(origin({ source: 'tier', tierId: 2532 })), ['Palier de métier n° 2532 · Travail du cuir', 'Arrivée : aucune date']],
        ['a recipe without tier', recipe(origin()), ['Aucune preuve', 'Blizzard ne donne pas de palier', 'Arrivée : aucune date']],
        ['a recipe at the tier zero', recipe(origin({ tierId: 0 })), ['Aucune preuve', 'Blizzard ne donne pas de palier', 'Arrivée : aucune date']],
        [
            'a recipe at an unknown tier',
            recipe(origin({ tierId: 2999, method: 'oldest_patch', patch: 90001, arrival: 8 })),
            ['Aucune preuve', 'Palier de métier n° 2999 · Travail du cuir, sans extension connue', 'Arrivée en Shadowlands · ATT · patch 9.0.1'],
        ],
    ])('tells %s', (_, element, lines) => {
        expect(recordedOrigin(element, NAMES)).toEqual(lines);
    });
});

describe('isSearchable', () => {
    it.each([['', false], ['k', false], [' k ', false], ['ko', true], ['7', true], [' 7 ', true]])('reads %j as %s', (text, expected) => {
        expect(isSearchable(text)).toBe(expected);
    });
});
