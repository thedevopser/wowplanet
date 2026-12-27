import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => {
    const { reactive } = await import('vue');
    const page = reactive({ url: '/character/hyjal/thrall/equipement', component: 'CharacterGatePage', props: {} });

    return {
        __page: page,
        Link: { name: 'Link', props: ['href'], template: '<a :href="href"><slot /></a>' },
        usePage: () => page,
    };
});

import { __page } from '@inertiajs/vue3';
import { expectNoAxeViolations } from '../tests/axe';
import { LEGACY_PALETTE, mountWithPlugins } from '../tests/helpers';
import AccessGate from './AccessGate.vue';

const OWN_CHARACTERS = [
    { name: 'Arthas', realm: 'Hyjal', realmSlug: 'hyjal', level: 90, classId: 6 },
    { name: 'Jaina', realm: 'Kirin Tor', realmSlug: 'kirin-tor', level: 85, classId: 8 },
    { name: 'Zuljin', realm: 'Dalaran', realmSlug: 'dalaran', level: 80, classId: 3 },
];

const invite = (locale = 'fr') => mountWithPlugins(AccessGate, { locale, props: { variant: 'anonymous' } });

const refuse = ({ ownCharacters = OWN_CHARACTERS, locale = 'fr' } = {}) => mountWithPlugins(AccessGate, {
    locale,
    props: { variant: 'refused', character: { name: 'Thrall', realm: 'Hyjal' }, ownCharacters },
});

const linkNamed = (wrapper, text) => wrapper.findAll('a').find((link) => link.text() === text)?.attributes('href');

beforeEach(() => Object.assign(__page, { url: '/character/hyjal/thrall/equipement', props: { auth: { rememberedDevice: false } } }));

describe('AccessGate for a visitor', () => {
    it('invites to log in, under a single first-level heading', async () => {
        const wrapper = await invite();

        expect(wrapper.findAll('h1').map((heading) => heading.text())).toEqual(['Les fiches sont réservées à leur propriétaire']);
        expect(wrapper.text()).toContain('Connectez-vous avec Battle.net pour ouvrir la fiche de vos personnages');
        expect(wrapper.find('[data-own-characters]').exists()).toBe(false);
    });

    it('leaves for Battle.net from the sheet and comes back to it, remembered', async () => {
        const wrapper = await invite();

        expect(wrapper.get('input[type="checkbox"]').element.checked).toBe(true);
        expect(wrapper.get('a').attributes('href')).toBe('/auth/blizzard/redirect?from=character&remember=1&return=%2Fcharacter%2Fhyjal%2Fthrall%2Fequipement');
    });

    it('speaks english on the english site', async () => {
        const wrapper = await invite('en');

        expect(wrapper.get('h1').text()).toBe('Character sheets are for their owners only');
    });

    it('shows no accessibility violation that axe can detect', async () => {
        await expectNoAxeViolations((await invite()).element);
    });
});

describe('AccessGate for another player', () => {
    it('names the character and says only its own sheets can be opened', async () => {
        const wrapper = await refuse();

        expect(wrapper.findAll('h1').map((heading) => heading.text())).toEqual(['Ce personnage n’est pas sur votre compte']);
        expect(wrapper.text()).toContain('Seules les fiches de vos propres personnages sont consultables. Thrall (Hyjal) n’appartient pas à votre compte Battle.net.');
        expect(wrapper.findComponent({ name: 'RememberMeLogin' }).exists()).toBe(false);
    });

    it('offers the characters of the account, each leading to its sheet', async () => {
        const wrapper = await refuse();

        expect(wrapper.get('[data-own-characters] h2').text()).toBe('Vos personnages');
        expect(wrapper.findAll('[data-own-characters] a').map((link) => link.attributes('href'))).toEqual([
            '/character/hyjal/arthas', '/character/kirin-tor/jaina', '/character/dalaran/zuljin',
        ]);
        expect(linkNamed(wrapper, 'Voir tous mes personnages')).toBe('/mon-compte');
    });

    it('leaves the list out when the account has no stored character, and keeps the ways out', async () => {
        const wrapper = await refuse({ ownCharacters: [] });

        expect(wrapper.find('[data-own-characters]').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('Vos personnages');
        expect(linkNamed(wrapper, 'Voir tous mes personnages')).toBe('/mon-compte');
        expect(linkNamed(wrapper, 'Actualisez la liste de vos personnages.')).toBeDefined();
    });

    it('refreshes the characters on Battle.net and comes back to the sheet', async () => {
        expect(linkNamed(await refuse(), 'Actualisez la liste de vos personnages.'))
            .toBe('/auth/blizzard/redirect?from=character&trigger=refresh&return=%2Fcharacter%2Fhyjal%2Fthrall%2Fequipement');
    });

    it('keeps the device remembered when it already is', async () => {
        __page.props.auth.rememberedDevice = true;

        expect(linkNamed(await refuse(), 'Actualisez la liste de vos personnages.')).toContain('remember=1');
    });

    it('speaks english on the english site', async () => {
        const wrapper = await refuse({ locale: 'en' });

        expect(wrapper.get('h1').text()).toBe('This character isn’t on your account');
        expect(wrapper.get('[data-own-characters] a').attributes('href')).toBe('/en/character/hyjal/arthas');
        expect(linkNamed(wrapper, 'See all my characters')).toBe('/en/my-account');
        expect(linkNamed(wrapper, 'Refresh your character list.')).toContain('lang=en');
    });

    it('is no error: neither alert nor colour of danger, tokens only', async () => {
        const html = (await refuse()).html();

        expect(html).not.toContain('role="alert"');
        expect(html).not.toMatch(/-(?:danger|warning)\b/);
        expect(html).not.toMatch(LEGACY_PALETTE);
    });

    it('shows no accessibility violation that axe can detect', async () => {
        await expectNoAxeViolations((await refuse()).element);
    });
});
