import { describe, it, expect, vi } from 'vitest';

vi.mock('@inertiajs/vue3', () => ({
    Head: { name: 'Head', render: () => null },
    Link: { name: 'Link', props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ url: '/base-de-donnees', props: {} }),
    router: { get: vi.fn(), visit: vi.fn(), on: vi.fn() },
}));

import DatabaseAchievementsPage from './DatabaseAchievementsPage.vue';
import DatabaseDecorsPage from './DatabaseDecorsPage.vue';
import DatabaseMountsPage from './DatabaseMountsPage.vue';
import DatabasePetsPage from './DatabasePetsPage.vue';
import DatabaseTransmogPage from './DatabaseTransmogPage.vue';
import { EAGER_IMAGE_ROWS } from '../utils/imageLoading';
import { mountWithPlugins } from '../tests/helpers';

const ROWS = EAGER_IMAGE_ROWS + 3;
const meta = { title: 'Base', description: 'Base', ogType: 'website', canonicalUrl: 'https://example.com/base-de-donnees' };
const items = Array.from({ length: ROWS }, (_, index) => ({
    id: index + 1,
    name_fr: `Entrée ${index + 1}`,
    icon_url: `https://render.worldofwarcraft.com/icons/56/entry-${index + 1}.jpg`,
    source: 'Vendeur',
    points: 10,
    slot: 'HEAD',
}));

describe.each([
    ['DatabaseMountsPage', DatabaseMountsPage],
    ['DatabasePetsPage', DatabasePetsPage],
    ['DatabaseDecorsPage', DatabaseDecorsPage],
    ['DatabaseAchievementsPage', DatabaseAchievementsPage],
    ['DatabaseTransmogPage', DatabaseTransmogPage],
])('%s', (_, page) => {
    async function icons() {
        const wrapper = await mountWithPlugins(page, { props: { meta, items, total: ROWS }, stubs: { SearchFilter: true } });

        return wrapper.findAll('tbody img');
    }

    it('reserves the box of every icon of the list before it loads', async () => {
        const sizes = (await icons()).map((img) => [img.attributes('width'), img.attributes('height')]);

        expect(sizes).toHaveLength(ROWS);
        expect(sizes.every(([width, height]) => width === '32' && height === '32')).toBe(true);
    });

    it('loads at once the icons of the first rows, and defers the others', async () => {
        const loadings = (await icons()).map((img) => img.attributes('loading'));

        expect(loadings).toEqual([...Array(EAGER_IMAGE_ROWS).fill('eager'), 'lazy', 'lazy', 'lazy']);
    });
});
