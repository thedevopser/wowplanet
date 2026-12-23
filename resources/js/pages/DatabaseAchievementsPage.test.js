import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('@inertiajs/vue3', () => ({
    Head: { name: 'Head', render: () => null },
    Link: { name: 'Link', props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ url: '/base-de-donnees/hauts-faits', props: {} }),
    router: { get: vi.fn(), visit: vi.fn(), on: vi.fn() },
}));

import { nextTick } from 'vue';
import { router } from '@inertiajs/vue3';
import DatabaseAchievementsPage from './DatabaseAchievementsPage.vue';
import { mountWithPlugins } from '../tests/helpers';

const meta = {
    title: 'Hauts-faits WoW | WowPlanet',
    heading: 'Hauts-faits',
    description: 'Hauts-faits',
    ogTitle: 'Hauts-faits', ogDescription: 'Hauts-faits', ogImage: '', ogUrl: '', ogType: 'website',
    canonicalUrl: 'https://example.com/base-de-donnees/hauts-faits', jsonLd: null,
};

const items = [
    { id: 1, name_fr: 'Explorateur', category_name: 'Exploration', icon_url: '', points: 10 },
    { id: 2, name_fr: 'Vétéran', category_name: 'PvP', icon_url: '', points: 25 },
];

const expansions = [{ id: 10, name: 'The War Within', slug: 'the-war-within', count: 500 }];

function mountPage(props = {}) {
    return mountWithPlugins(DatabaseAchievementsPage, {
        props: {
            meta, expansion: null, search: null, items, expansions,
            total: 2, current_page: 1, last_page: 3, ...props,
        },
        stubs: { SearchFilter: true, CollectionIcon: true },
    });
}

describe('DatabaseAchievementsPage', () => {
    it('titles the page with the heading sent by the server', async () => {
        const wrapper = await mountPage({ meta: { ...meta, heading: 'Hauts-faits Battle for Azeroth' } });

        expect(wrapper.get('h1').text()).toBe('Hauts-faits Battle for Azeroth');
    });

    it('opens the Wowhead page of an entry from anywhere on its row, in a new tab', async () => {
        const wrapper = await mountPage();
        const link = wrapper.find('tbody tr a');

        expect(link.attributes('href')).toContain('https://www.wowhead.com/fr/');
        expect(link.attributes('target')).toBe('_blank');
        expect(link.classes()).toEqual(expect.arrayContaining(['after:absolute', 'after:inset-0']));
    });

    beforeEach(() => vi.clearAllMocks());

    it('renders heading and items from props', async () => {
        const wrapper = await mountPage();
        expect(wrapper.text()).toContain('Hauts-faits');
        expect(wrapper.text()).toContain('Explorateur');
        expect(wrapper.text()).toContain('Vétéran');
    });

    it('triggers a partial Inertia visit on page change', async () => {
        const wrapper = await mountPage();
        await wrapper.findComponent({ name: 'DatabasePagination' }).vm.$emit('page-change', 2);

        expect(router.get).toHaveBeenCalledWith(
            '/base-de-donnees/hauts-faits',
            expect.objectContaining({ page: 2 }),
            expect.objectContaining({ preserveState: true, only: expect.arrayContaining(['items']) }),
        );
    });

    it('triggers a partial Inertia visit on debounced search', async () => {
        const wrapper = await mountPage();
        await wrapper.findComponent({ name: 'SearchFilter' }).vm.$emit('search-debounced', 'explo');

        expect(router.get).toHaveBeenCalledWith(
            '/base-de-donnees/hauts-faits',
            expect.objectContaining({ page: 1, search: 'explo' }),
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('shows empty state when no items', async () => {
        const wrapper = await mountPage({ items: [], total: 0, last_page: 1 });
        expect(wrapper.text()).toContain('Aucun résultat trouvé');
    });

    it('lays the catalogue out in a captioned table, without a dead loading line', async () => {
        const wrapper = await mountPage();

        expect(wrapper.find('table caption').text()).toBe('Liste des hauts-faits');
        expect(wrapper.text()).not.toContain('Chargement');
    });

    it('edges its header with the colour of its section', async () => {
        const wrapper = await mountPage();

        expect(wrapper.find('[data-section-rule]').attributes('style')).toContain('border-left-color');
    });

    it('dims the table while another page loads', async () => {
        const wrapper = await mountPage();

        await wrapper.findComponent({ name: 'DatabasePagination' }).vm.$emit('page-change', 2);
        router.get.mock.calls.at(-1)[2].onStart();
        await nextTick();

        expect(wrapper.find('table').attributes('aria-busy')).toBe('true');
    });

    it('offers the pagination above and below the table', async () => {
        const wrapper = await mountPage();
        const paginations = wrapper.findAllComponents({ name: 'DatabasePagination' });

        expect(paginations.map((pagination) => pagination.props('placement'))).toEqual(['top', 'bottom']);
        expect(paginations[0].element.compareDocumentPosition(wrapper.find('table').element) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    });
});

describe('DatabaseAchievementsPage categories in english', () => {
    it('names the category of an achievement in english, the french one as a fallback', async () => {
        const wrapper = await mountWithPlugins(DatabaseAchievementsPage, {
            locale: 'en',
            props: {
                meta, expansion: null, search: null, expansions, total: 2, current_page: 1, last_page: 1,
                items: [{ ...items[0], category_name_en: 'Exploring' }, items[1]],
            },
            stubs: { SearchFilter: true, CollectionIcon: true },
        });

        expect(wrapper.text()).toContain('Exploring');
        expect(wrapper.text()).toContain('PvP');
        expect(wrapper.text()).not.toContain('Exploration');
    });
});

describe('synchronisation date', () => {
    it('tells under the heading when the data was last synchronised', async () => {
        const wrapper = await mountPage({ lastSyncedAt: '2026-12-10T10:15:00+00:00' });

        expect(wrapper.get('header time').text()).toBe('Données synchronisées le 10 décembre 2026');
    });

    it('says nothing about synchronisation without a successful import', async () => {
        const wrapper = await mountPage({ lastSyncedAt: null });

        expect(wrapper.find('time').exists()).toBe(false);
    });
});

describe('introduction', () => {
    it('opens the listing with the introduction written by the server', async () => {
        const wrapper = await mountPage({ meta: { ...meta, introduction: '42 éléments de Legion.' } });

        expect(wrapper.get('header [data-introduction]').text()).toBe('42 éléments de Legion.');
    });
});
