import { describe, it, expect, vi } from 'vitest';

const page = vi.hoisted(() => ({ url: '/base-de-donnees/montures', props: {} }));

vi.mock('@inertiajs/vue3', () => ({
    Head: { name: 'Head', render: () => null },
    Link: { name: 'Link', props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => page,
    router: { get: vi.fn(), visit: vi.fn(), on: vi.fn() },
}));

import DatabaseMountsPage from './DatabaseMountsPage.vue';
import { mountWithPlugins } from '../tests/helpers';
import { expectNoAxeViolations } from '../tests/axe';

const meta = {
    title: 'Montures WoW | WowPlanet',
    heading: 'Montures',
    description: 'Montures',
    ogTitle: 'Montures', ogDescription: 'Montures', ogImage: '', ogUrl: '', ogType: 'website',
    canonicalUrl: 'https://example.com/base-de-donnees/montures', jsonLd: null,
};

const items = [
    { id: 1, name_fr: 'Destrier noir', source: 'Vendeur', icon_url: '', source_spell_id: 100 },
    { id: 2, name_fr: 'Loup rapide', source: 'Vendeur', icon_url: '', source_spell_id: 101 },
    { id: 3, name_fr: 'Dragon rouge', source: 'Raid', icon_url: '', source_spell_id: 102 },
];

const categories = [
    { slug: 'flying', name: 'Volantes', count: 50 },
    { slug: 'ground', name: 'Terrestres', count: 80 },
];

function mountPage(props = {}) {
    return mountWithPlugins(DatabaseMountsPage, {
        props: { meta, category: null, items, categories, total: 942, ...props },
        stubs: { SearchFilter: true, CollectionIcon: true },
    });
}

describe('DatabaseMountsPage', () => {
    it('titles the page with the heading sent by the server', async () => {
        const wrapper = await mountPage({ meta: { ...meta, heading: 'Montures Battle for Azeroth' } });

        expect(wrapper.get('h1').text()).toBe('Montures Battle for Azeroth');
    });

    it('opens the Wowhead page of an entry from anywhere on its row, in a new tab', async () => {
        const wrapper = await mountPage();
        const link = wrapper.find('tbody tr a');

        expect(link.attributes('href')).toContain('https://www.wowhead.com/fr/');
        expect(link.attributes('target')).toBe('_blank');
        expect(link.classes()).toEqual(expect.arrayContaining(['after:absolute', 'after:inset-0']));
    });

    it('renders heading "Montures" and total count', async () => {
        const wrapper = await mountPage();
        expect(wrapper.text()).toContain('Montures');
        expect(wrapper.text()).toContain('942');
    });

    it('displays items from props', async () => {
        const wrapper = await mountPage();
        expect(wrapper.text()).toContain('Destrier noir');
        expect(wrapper.text()).toContain('Raid');
    });

    it('shows category item count (not global total) when a category is active', async () => {
        const wrapper = await mountPage({ category: 'flying' });
        expect(wrapper.text()).toContain('3');
    });

    it('search filters items by name', async () => {
        const wrapper = await mountPage();
        expect(wrapper.text()).toContain('Destrier noir');

        wrapper.vm.search = 'dragon';
        await wrapper.vm.$nextTick();

        expect(wrapper.text()).toContain('Dragon rouge');
        expect(wrapper.text()).not.toContain('Destrier noir');
    });

    it('shows empty state when no items', async () => {
        const wrapper = await mountPage({ items: [], total: 0 });
        expect(wrapper.text()).toContain('Aucun résultat trouvé');
    });

    it('lays the catalogue out in a captioned table, without a dead loading line', async () => {
        const wrapper = await mountPage();

        expect(wrapper.find('table caption').text()).toBe('Liste des montures');
        expect(wrapper.text()).not.toContain('Chargement');
    });

    it('edges its header with the colour of its section', async () => {
        const wrapper = await mountPage();

        expect(wrapper.find('[data-section-rule]').attributes('style')).toContain('border-left-color');
    });

    const manyItems = Array.from({ length: 120 }, (_, index) => ({ id: index + 1, name_fr: `Objet ${index + 1}`, source: 'Vendeur', icon_url: '' }));

    it('shows the list fifty rows at a time', async () => {
        const wrapper = await mountPage({ items: manyItems, total: 120 });
        const pagination = wrapper.findComponent({ name: 'DatabasePagination' });

        expect(wrapper.findAll('tbody tr')).toHaveLength(50);
        expect(pagination.props()).toEqual(expect.objectContaining({ currentPage: 1, lastPage: 3, total: 120, label: 'Pages des montures' }));

        await pagination.vm.$emit('page-change', 3);

        expect(wrapper.findAll('tbody tr')).toHaveLength(20);
        expect(wrapper.find('tbody').text()).toContain('Objet 101');
    });

    it('goes back to the first page for a new search', async () => {
        const wrapper = await mountPage({ items: manyItems, total: 120 });

        await wrapper.findComponent({ name: 'DatabasePagination' }).vm.$emit('page-change', 3);
        await wrapper.findComponent({ name: 'SearchFilter' }).vm.$emit('update:search', 'Objet');

        expect(wrapper.findComponent({ name: 'DatabasePagination' }).props('currentPage')).toBe(1);
    });

    it('offers the pagination above and below the table', async () => {
        const wrapper = await mountPage({ items: manyItems, total: 120 });
        const paginations = wrapper.findAllComponents({ name: 'DatabasePagination' });

        expect(paginations.map((pagination) => pagination.props('placement'))).toEqual(['top', 'bottom']);
        expect(paginations[0].element.compareDocumentPosition(wrapper.find('table').element) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    });

    it('shows no accessibility violation that axe can detect', async () => {
        const wrapper = await mountPage();

        await expectNoAxeViolations(wrapper.element);
    });

    it('shows the source in French', async () => {
        const wrapper = await mountPage({ items: [{ id: 9, name_fr: 'Objet', source: 'Heirlooms', icon_url: '' }] });

        expect(wrapper.find('tbody').text()).toContain('Héritages');
        expect(wrapper.find('tbody').text()).not.toContain('Heirlooms');
    });

    it('names an unknown source as such', async () => {
        const wrapper = await mountPage({ items: [{ id: 9, name_fr: 'Objet', source: null, icon_url: '' }] });

        expect(wrapper.find('tbody').text()).toContain('Inconnu');
    });

    it('names the active category in French', async () => {
        const wrapper = await mountPage({ category: 'past-limited-time', categories: [{ slug: 'past-limited-time', name: 'Past Limited Time', count: 1 }] });

        expect(wrapper.find('header').text()).toContain('Ancien durée limitée');
    });
});

describe('DatabaseMountsPage in english', () => {
    it('shows the english names, the curated sources as is and the english Wowhead links', async () => {
        page.props = { locale: 'en' };
        const wrapper = await mountWithPlugins(DatabaseMountsPage, {
            locale: 'en',
            props: { meta: { ...meta, heading: 'Flying Mounts' }, category: 'flying', items: [{ id: 1, name_fr: 'Destrier noir', name_en: 'Black Stallion', source: 'Vendor', icon_url: '', source_spell_id: 100 }], categories: [{ slug: 'flying', name: 'Flying', count: 1 }], total: 1 },
            stubs: { SearchFilter: true, CollectionIcon: true },
        });
        page.props = {};

        const link = wrapper.get('tbody a');

        expect(link.text()).toBe('Black Stallion');
        expect(link.attributes('href')).toBe('https://www.wowhead.com/spell=100');
        expect(wrapper.text()).toContain('Vendor');
        expect(wrapper.get('h1').text()).toBe('Flying Mounts');
        expect(wrapper.text()).toContain('Flying');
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
