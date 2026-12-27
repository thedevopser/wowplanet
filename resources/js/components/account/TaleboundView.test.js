import { vi, describe, it, expect, beforeEach } from 'vitest';
import { flushPromises } from '@vue/test-utils';
import axios from 'axios';

const page = vi.hoisted(() => ({ url: '/mon-compte/talebound', props: {} }));

vi.mock('@inertiajs/vue3', () => ({ usePage: () => page, router: { replace: vi.fn() } }));
vi.mock('axios');

import { mountWithPlugins } from '../../tests/helpers';
import { expectNoAxeViolations } from '../../tests/axe';
import TaleboundView from './TaleboundView.vue';

const item = (id, name, isCompleted, wowhead = null) => ({ id, name, icon_url: null, wowhead, is_completed: isCompleted });

const kind = (name, items, available = true) => ({
    kind: name,
    available,
    owned: available ? items.filter((entry) => entry.is_completed).length : 0,
    total: items.length,
    items,
});

const talebound = {
    kinds: [
        kind('mount', [item(3134, 'Broyeur taillé dans la pierre', false, 'spell=1250002'), item(3000, 'Livre d’histoires lié à l’ombre', true, 'spell=1250000')]),
        kind('pet', [item(5171, 'Zyg’ee', false, 'npc=250001')]),
        kind('toy', [item(1793, 'Pierre de foyer maudite des forêts', null, 'item=288912')], false),
        kind('title', [item(813, 'l’oreille attentive', true, 'achievement=64139')]),
    ],
    achievements: {
        available: true,
        completed: 1,
        total: 2,
        items: [
            { id: 64139, name: 'Des histoires à partager', icon_url: null, is_completed: true },
            { id: 63729, name: 'Le géant du bois de Verchardon', icon_url: null, is_completed: false },
        ],
    },
};

const ready = (data = { talebound, updatedAt: '2026-12-05T10:00:00Z' }) => ({ data: { status: 'ready', data } });

const mountView = (options = {}) => mountWithPlugins(TaleboundView, options);
const summary = (wrapper, name) => wrapper.get(`[data-summary="${name}"]`);
const section = (wrapper, name) => wrapper.get(`[data-kind="${name}"]`);

describe('TaleboundView', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        page.props = {};
    });

    it('asks to refresh the account for what its expired token no longer opens, and to retry for the rest', async () => {
        page.props = { auth: { blizzardAccess: 'expired' } };
        axios.get.mockResolvedValueOnce(ready({
            talebound: { ...talebound, kinds: talebound.kinds.map((entry) => ({ ...entry, available: false })) },
            updatedAt: '2026-12-05T10:00:00Z',
        }));

        const wrapper = await mountView();
        await flushPromises();

        for (const name of ['mount', 'pet', 'toy']) {
            expect(section(wrapper, name).get('[data-unavailable]').text()).toBe('Cette partie demande d’actualiser les données de votre compte.');
        }
        expect(section(wrapper, 'title').get('[data-unavailable]').text()).toContain('réessayez avec « Mettre à jour »');
    });

    it('reads the account progress from its endpoint', async () => {
        axios.get.mockResolvedValueOnce(ready());

        await mountView();
        await flushPromises();

        expect(axios.get).toHaveBeenCalledWith('/api/account/talebound');
    });

    it('sums up each kind and the achievements, owned out of total, with a gauge', async () => {
        axios.get.mockResolvedValueOnce(ready());

        const wrapper = await mountView();
        await flushPromises();

        expect(summary(wrapper, 'mount').text()).toContain('Montures');
        expect(summary(wrapper, 'mount').text()).toContain('1 / 2');
        expect(summary(wrapper, 'mount').find('[role="progressbar"]').attributes('aria-valuenow')).toBe('1');
        expect(summary(wrapper, 'title').text()).toContain('1 / 1');
        expect(summary(wrapper, 'achievements').text()).toContain('1 / 2');
    });

    it('lists each kind, what is missing first, what is owned marked as done', async () => {
        axios.get.mockResolvedValueOnce(ready());

        const wrapper = await mountView();
        await flushPromises();

        const mounts = section(wrapper, 'mount').findAll('li');
        expect(mounts.map((entry) => entry.text())).toEqual([
            expect.stringContaining('Broyeur taillé dans la pierre'),
            expect.stringContaining('Livre d’histoires lié à l’ombre'),
        ]);
        expect(mounts[1].text()).toContain('Fait');
        expect(mounts[0].text()).toContain('À faire');
    });

    it('links every reward to Wowhead, in the language of the page', async () => {
        axios.get.mockResolvedValueOnce(ready());

        const wrapper = await mountView();
        await flushPromises();

        expect(section(wrapper, 'mount').find('a').attributes('href')).toBe('https://www.wowhead.com/fr/spell=1250002');
        expect(section(wrapper, 'pet').find('a').attributes('href')).toBe('https://www.wowhead.com/fr/npc=250001');
        expect(section(wrapper, 'achievements').find('a').attributes('href')).toBe('https://www.wowhead.com/fr/achievement=63729');
    });

    it('falls back on a Wowhead search for a reward without a known identifier', async () => {
        axios.get.mockResolvedValueOnce(ready({ talebound: { ...talebound, kinds: [kind('mount', [item(3200, 'Monture inconnue', false)])] }, updatedAt: null }));

        const wrapper = await mountView();
        await flushPromises();

        expect(section(wrapper, 'mount').find('a').attributes('href')).toBe('https://www.wowhead.com/fr/search?q=Monture%20inconnue');
    });

    it('says that a kind could not be read, without counting it', async () => {
        axios.get.mockResolvedValueOnce(ready());

        const wrapper = await mountView();
        await flushPromises();

        expect(summary(wrapper, 'toy').text()).toContain('Indisponible');
        expect(summary(wrapper, 'toy').find('[role="progressbar"]').exists()).toBe(false);
        expect(section(wrapper, 'toy').find('[data-unavailable]').exists()).toBe(true);
        expect(section(wrapper, 'toy').text()).not.toContain('Fait');
        expect(section(wrapper, 'toy').text()).not.toContain('À faire');
    });

    it('says what the view shows, shared by the whole account', async () => {
        axios.get.mockResolvedValueOnce(ready());

        const wrapper = await mountView();
        await flushPromises();

        expect(wrapper.text()).toContain('Les récompenses du mode Talebound (« Les entrelacs de l’histoire ») que votre compte a déjà obtenues, et celles qui lui manquent.');
    });

    it('pages a long list twelve at a time, what is missing first', async () => {
        const items = Array.from({ length: 30 }, (_, index) => ({ id: 70000 + index, name: `Haut fait ${String(index).padStart(2, '0')}`, icon_url: null, is_completed: index < 5 }));
        axios.get.mockResolvedValueOnce(ready({ talebound: { ...talebound, achievements: { available: true, completed: 5, total: 30, items } }, updatedAt: null }));

        const wrapper = await mountView();
        await flushPromises();

        const achievements = () => section(wrapper, 'achievements');
        expect(achievements().findAll('li a').map((link) => link.text())).toHaveLength(12);
        expect(achievements().find('li a').text()).toBe('Haut fait 05');
        expect(achievements().find('nav').attributes('aria-label')).toBe('Pages de Hauts-faits');

        await achievements().get('[aria-label="Page 3"]').trigger('click');

        expect(achievements().findAll('li a').map((link) => link.text())).toEqual(['Haut fait 29', 'Haut fait 00', 'Haut fait 01', 'Haut fait 02', 'Haut fait 03', 'Haut fait 04']);
    });

    it('does not page a short list', async () => {
        axios.get.mockResolvedValueOnce(ready());

        const wrapper = await mountView();
        await flushPromises();

        expect(section(wrapper, 'mount').find('nav').exists()).toBe(false);
    });

    it('refreshes the progress on demand', async () => {
        axios.get.mockResolvedValue(ready());
        axios.post.mockResolvedValueOnce({ data: { success: true } });

        const wrapper = await mountView();
        await flushPromises();
        await wrapper.get('[data-refresh]').trigger('click');
        await flushPromises();

        expect(axios.post).toHaveBeenCalledWith('/api/account/talebound/refresh');
        expect(axios.get).toHaveBeenCalledTimes(2);
    });

    it('says so when the catalogue of the mode is empty', async () => {
        const empty = { kinds: talebound.kinds.map((entry) => ({ ...entry, owned: 0, total: 0, items: [] })), achievements: { available: true, completed: 0, total: 0, items: [] } };
        axios.get.mockResolvedValueOnce(ready({ talebound: empty, updatedAt: null }));

        const wrapper = await mountView();
        await flushPromises();

        expect(wrapper.text()).toContain('Catalogue Talebound pas encore importé');
    });

    it('offers to try again when the progress cannot be loaded', async () => {
        axios.get.mockRejectedValueOnce({ response: { status: 500 } });

        const wrapper = await mountView();
        await flushPromises();

        expect(wrapper.text()).toContain('La progression Talebound n’a pas pu être chargée.');
    });

    it('speaks english under /en', async () => {
        axios.get.mockResolvedValueOnce(ready());

        const wrapper = await mountView({ locale: 'en' });
        await flushPromises();

        expect(summary(wrapper, 'mount').text()).toContain('Mounts');
        expect(wrapper.text()).toContain('The Talebound rewards your account has already earned, and those it still misses.');
        expect(section(wrapper, 'mount').find('a').attributes('href')).toBe('https://www.wowhead.com/spell=1250002');
    });

    it('shows no accessibility violation that axe can detect', async () => {
        axios.get.mockResolvedValueOnce(ready());

        const wrapper = await mountView({ attachTo: document.body });
        await flushPromises();

        await expectNoAxeViolations(wrapper.element);
        wrapper.unmount();
    });
});
