import { describe, it, expect, vi, beforeEach } from 'vitest';

const page = vi.hoisted(() => ({ url: '/base-de-donnees/quetes', props: {} }));

vi.mock('@inertiajs/vue3', () => ({
    Head: { name: 'Head', render: () => null },
    Link: { name: 'Link', props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => page,
    router: { get: vi.fn(), visit: vi.fn(), on: vi.fn() },
}));

import { nextTick } from 'vue';
import { router } from '@inertiajs/vue3';
import DatabaseQuestsPage from './DatabaseQuestsPage.vue';
import { mountWithPlugins } from '../tests/helpers';

const meta = {
    title: 'Quêtes WoW | WowPlanet',
    heading: 'Quêtes',
    description: 'Quêtes',
    ogTitle: 'Quêtes', ogDescription: 'Quêtes', ogImage: '', ogUrl: '', ogType: 'website',
    canonicalUrl: 'https://example.com/base-de-donnees/quetes', jsonLd: null,
};

const items = [
    { id: 1, name_fr: 'La grande chasse', zone_name: 'Vallée', faction: 'Alliance' },
    { id: 2, name_fr: 'Le trésor perdu', zone_name: 'Désert', faction: 'Horde' },
];

function mountPage(props = {}) {
    return mountWithPlugins(DatabaseQuestsPage, {
        props: {
            meta, search: null, items,
            total: 2, current_page: 1, last_page: 3, ...props,
        },
        stubs: { SearchFilter: true },
    });
}

describe('DatabaseQuestsPage', () => {
    it('titles the page with the heading sent by the server', async () => {
        const wrapper = await mountPage({ meta: { ...meta, heading: 'Quêtes Battle for Azeroth' } });

        expect(wrapper.get('h1').text()).toBe('Quêtes Battle for Azeroth');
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
        expect(wrapper.text()).toContain('Quêtes');
        expect(wrapper.text()).toContain('La grande chasse');
        expect(wrapper.text()).toContain('Le trésor perdu');
    });

    it('triggers a partial Inertia visit on page change', async () => {
        const wrapper = await mountPage();
        await wrapper.findComponent({ name: 'DatabasePagination' }).vm.$emit('page-change', 2);

        expect(router.get).toHaveBeenCalledWith(
            '/base-de-donnees/quetes',
            expect.objectContaining({ page: 2 }),
            expect.objectContaining({ preserveState: true }),
        );
    });

    it('triggers a partial Inertia visit on debounced search', async () => {
        const wrapper = await mountPage();
        await wrapper.findComponent({ name: 'SearchFilter' }).vm.$emit('search-debounced', 'trésor');

        expect(router.get).toHaveBeenCalledWith(
            '/base-de-donnees/quetes',
            expect.objectContaining({ page: 1, search: 'trésor' }),
            expect.objectContaining({ preserveScroll: true }),
        );
    });

    it('shows empty state when no items', async () => {
        const wrapper = await mountPage({ items: [], total: 0, last_page: 1 });
        expect(wrapper.text()).toContain('Aucun résultat trouvé');
    });

    it('lays the catalogue out in a captioned table, without a dead loading line', async () => {
        const wrapper = await mountPage();

        expect(wrapper.find('table caption').text()).toBe('Liste des quêtes');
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

describe('DatabaseQuestsPage in english', () => {
    it('shows the english name and zone of a quest, linked to the english Wowhead', async () => {
        page.props = { locale: 'en' };
        const wrapper = await mountWithPlugins(DatabaseQuestsPage, {
            locale: 'en',
            props: { meta, items: [{ id: 7, name_fr: 'La tâche', name_en: 'The Chore', zone_name: 'Durotar FR', zone_name_en: 'Durotar', faction: null }], total: 1 },
            stubs: { SearchFilter: true },
        });
        page.props = {};

        expect(wrapper.get('tbody a').text()).toBe('The Chore');
        expect(wrapper.get('tbody a').attributes('href')).toBe('https://www.wowhead.com/quest=7');
        expect(wrapper.get('tbody').text()).toContain('Durotar');
        expect(wrapper.get('tbody').text()).not.toContain('Durotar FR');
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

describe('subtitle', () => {
    it('names the expansion of an empty page', async () => {
        const wrapper = await mountPage({ items: [], total: 0, last_page: 1, expansion_name: 'Non classé' });

        expect(wrapper.get('header').text()).toContain('Non classé');
        expect(wrapper.get('header').text()).not.toContain('Toutes les extensions');
    });
});
