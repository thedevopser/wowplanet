import { describe, it, expect } from 'vitest';
import { hasExpiredAccess, loginOrigin, loginUrl } from './auth';

describe('loginUrl', () => {
    it('starts the login from a french page without naming its language', () => {
        expect(loginUrl('fr')).toBe('/auth/blizzard/redirect');
    });

    it('names the language of an english page, to come back to it after the login', () => {
        expect(loginUrl('en')).toBe('/auth/blizzard/redirect?lang=en');
    });

    it('carries where the login starts from and where to come back', () => {
        expect(loginUrl('en', { from: 'database', list: 'mounts', return: '/en/database/mounts?expansion=11' }))
            .toBe('/auth/blizzard/redirect?lang=en&from=database&list=mounts&return=%2Fen%2Fdatabase%2Fmounts%3Fexpansion%3D11');
    });

    it('says when it refreshes the account instead of signing in', () => {
        expect(loginUrl('fr', { from: 'account', trigger: 'refresh', return: '/mon-compte' }))
            .toBe('/auth/blizzard/redirect?from=account&trigger=refresh&return=%2Fmon-compte');
    });

    it('asks to be remembered only when told to', () => {
        expect(loginUrl('fr', { trigger: 'refresh', remember: true, return: '/faq' })).toBe('/auth/blizzard/redirect?trigger=refresh&remember=1&return=%2Ffaq');
        expect(loginUrl('fr', { remember: false })).toBe('/auth/blizzard/redirect');
    });

    it('leaves out what the origin does not name', () => {
        expect(loginUrl('fr', { from: 'character', return: '/character/hyjal/thrall' }))
            .toBe('/auth/blizzard/redirect?from=character&return=%2Fcharacter%2Fhyjal%2Fthrall');
    });
});

describe('loginOrigin', () => {
    it.each([
        ['DatabaseMountsPage', 'mounts'],
        ['DatabasePetsPage', 'pets'],
        ['DatabaseDecorsPage', 'decors'],
        ['DatabaseTransmogPage', 'appearances'],
        ['DatabaseAchievementsPage', 'achievements'],
        ['DatabaseQuestsPage', 'quests'],
        ['DatabaseProfessionsPage', 'recipes'],
    ])('names the database list of %s', (component, list) => {
        expect(loginOrigin(component, '/base-de-donnees/x?page=2')).toEqual({ from: 'database', list, return: '/base-de-donnees/x?page=2' });
    });

    it('names the database without a list from its index', () => {
        expect(loginOrigin('DatabaseIndexPage', '/base-de-donnees')).toEqual({ from: 'database', return: '/base-de-donnees' });
    });

    it.each(['CharacterPage', 'CharacterGatePage'])('names a character sheet from %s', (component) => {
        expect(loginOrigin(component, '/character/hyjal/thrall')).toEqual({ from: 'character', return: '/character/hyjal/thrall' });
    });

    it.each(['AccountSignInPage', 'AccountPage'])('names the account from %s', (component) => {
        expect(loginOrigin(component, '/mon-compte/score')).toEqual({ from: 'account', return: '/mon-compte/score' });
    });

    it('comes back to any other page without naming where it is', () => {
        expect(loginOrigin('FaqPage', '/faq')).toEqual({ return: '/faq' });
    });

    it.each(['/', '/en', '/?utm=x'])('leaves the home page %s to the account hub', (url) => {
        expect(loginOrigin('HomePage', url)).toEqual({});
    });
});

describe('hasExpiredAccess', () => {
    it('recognises a player whose Battle.net token has expired', () => {
        expect(hasExpiredAccess({ blizzardAccess: 'expired' })).toBe(true);
    });

    it.each([[{ blizzardAccess: 'valid' }], [{ blizzardAccess: null }], [undefined]])('says nothing has expired for %o', (auth) => {
        expect(hasExpiredAccess(auth)).toBe(false);
    });
});
