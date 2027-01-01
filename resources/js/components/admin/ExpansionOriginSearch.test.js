import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises } from '@vue/test-utils';

const { router } = vi.hoisted(() => ({ router: { push: vi.fn(), replace: vi.fn() } }));

vi.mock('@inertiajs/vue3', () => ({ router, usePage: () => ({ props: {} }) }));

import axios from 'axios';
vi.mock('axios');

import { mountWithPlugins } from '../../tests/helpers';
import { expectNoAxeViolations } from '../../tests/axe';
import ExpansionOriginSearch from './ExpansionOriginSearch.vue';

const NAMES = { 0: 'Classic', 3: 'Cataclysm', 99: 'Non classé' };
const DEBOUNCE = 300;

const quest = (overrides = {}) => ({
    type: 'quest', id: 25205, nameFr: 'Le loup et le kodo', nameEn: 'The Wolf and The Kodo', profession: null, wowheadId: 25205, expansion: 3,
    origin: { source: 'blizzard', method: 'client', version: '4.4.2.60895', patch: null, tierId: null, arrival: null }, ...overrides,
});
const recipe = () => quest({
    type: 'recipe', id: 3343, nameFr: 'Sac en cuir de kodo', nameEn: null, profession: 'Travail du cuir', wowheadId: 5081, expansion: 0,
    origin: { source: 'tier', method: 'spell', version: '1.14.4.51829', patch: null, tierId: 2532, arrival: 0 },
});
const answer = (items, overrides = {}) => ({ data: { items, total: items.length, page: 1, pageCount: 1, perPage: 50, ...overrides } });
const deferred = () => {
    let settle;
    const promise = new Promise((resolve) => (settle = resolve));

    return { promise, settle };
};

let wrapper;

async function mountSearch(address = {}) {
    wrapper = await mountWithPlugins(ExpansionOriginSearch, {
        props: { address: { search: '', type: null, page: 1, ...address }, expansionNames: NAMES },
        attachTo: document.body,
    });

    return wrapper;
}

// What Inertia does with a client-side visit: the props change, without a request.
const follow = (method) => method.mockImplementation(({ props }) => {
    wrapper.setProps({ address: props({ originSearch: null }).originSearch });
});

// The texts of an element, one space between two of them whatever the markup.
const spaced = (found) => found.html().replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
const field = () => wrapper.get('input[type="search"]');
const rows = () => wrapper.findAll('tbody tr');
const list = () => wrapper.find('[data-role="list"]');
const button = (label) => wrapper.findAll('button').find((candidate) => candidate.text() === label);
const lastUrl = (method) => method.mock.calls.at(-1)[0].url;
const requested = () => axios.get.mock.calls.map(([, { params }]) => params);

async function type(text) {
    await field().setValue(text);
    await vi.advanceTimersByTimeAsync(DEBOUNCE);
    await flushPromises();
}

beforeEach(() => {
    vi.useFakeTimers();
    vi.resetAllMocks();
    follow(router.push);
    follow(router.replace);
    axios.get.mockResolvedValue(answer([quest()]));
});

afterEach(() => {
    wrapper?.unmount();
    vi.useRealTimers();
});

describe('ExpansionOriginSearch', () => {
    it('invites to search before anything is typed, and for a single letter', async () => {
        await mountSearch();
        expect(spaced(wrapper)).toContain('Cherchez un élément Son nom en français ou en anglais, ou son identifiant.');

        await type('k');

        expect(wrapper.text()).toContain('Cherchez un élément');
        expect(axios.get).not.toHaveBeenCalled();
    });

    it('searches once the typing stops, and keeps the text in the address', async () => {
        await mountSearch();

        await field().setValue('kod');
        await vi.advanceTimersByTimeAsync(DEBOUNCE - 1);
        await type('kodo');

        expect(requested()).toEqual([{ search: 'kodo', type: null, page: 1 }]);
        expect(axios.get.mock.calls[0][0]).toBe('/api/admin/expansion-origins');
        expect(lastUrl(router.replace)).toBe('/admin/expansions?view=search&search=kodo');
        expect(router.push).not.toHaveBeenCalled();
    });

    it('searches an identifier from its first digit', async () => {
        await mountSearch();

        await type('7');

        expect(requested()).toEqual([{ search: '7', type: null, page: 1 }]);
    });

    it('does not start again for a space typed around the text', async () => {
        await mountSearch({ search: 'kodo', page: 2 });

        await type('kodo ');

        expect(router.replace).not.toHaveBeenCalled();
        expect(field().element.value).toBe('kodo ');
    });

    it('opens the search of the address, and shows the expansion, the origin and both names', async () => {
        axios.get.mockResolvedValue(answer([quest(), recipe()], { total: 22 }));
        await mountSearch({ search: 'kodo', type: 'quest', page: 2 });

        expect(field().element.value).toBe('kodo');
        expect(requested()).toEqual([{ search: 'kodo', type: 'quest', page: 2 }]);
        expect(wrapper.get('[role="status"]').text()).toBe('22 éléments');
        expect(spaced(rows()[0])).toContain('The Wolf and The Kodo');
        expect(spaced(rows()[0])).toContain('Quête 25205');
        expect(rows()[0].get('a').attributes('href')).toBe('https://www.wowhead.com/fr/quest=25205');
        expect(rows()[0].findAll('td')[1].text()).toBe('Cataclysm');
        expect(rows()[0].findAll('td')[2].text()).toBe('Blizzard · premier client 4.4.2');
        expect(rows()[1].findAll('[data-line]').map((line) => line.text())).toEqual([
            'Palier de métier n° 2532 · Travail du cuir',
            'Arrivée en Classic · Blizzard · sort, client 1.14.4',
        ]);
        expect(rows()[1].get('a').attributes('href')).toBe('https://www.wowhead.com/fr/spell=5081');
    });

    it('does not repeat a name that is the same in both languages', async () => {
        axios.get.mockResolvedValue(answer([quest({ nameFr: 'Kodo', nameEn: 'Kodo' })]));
        await mountSearch({ search: 'kodo' });

        expect(rows()[0].findAll('p').map((line) => line.text())).toEqual(['Quête 25205']);
    });

    it('shows the English name of an element without a French one', async () => {
        axios.get.mockResolvedValue(answer([quest({ nameFr: '' })]));
        await mountSearch({ search: 'kodo' });

        expect(rows()[0].get('a').text()).toContain('The Wolf and The Kodo');
        expect(rows()[0].findAll('p')).toHaveLength(1);
    });

    it('says that an origin is not recorded, and why', async () => {
        axios.get.mockResolvedValue(answer([quest({ origin: null })]));
        await mountSearch({ search: 'kodo' });

        expect(rows()[0].findAll('td')[2].text()).toBe('Non enregistrée');
        expect(wrapper.get('[role="status"]').text()).toContain('Une origine manque tant que l’élément n’est pas passé par la règle. Le prochain reclassement l’enregistre.');
    });

    it('does not explain a missing origin when every one is recorded', async () => {
        await mountSearch({ search: 'kodo' });

        expect(wrapper.text()).not.toContain('Une origine manque');
    });

    it('offers the three types, and goes back to the first page when one is chosen', async () => {
        await mountSearch({ search: 'kodo', page: 2 });

        expect(wrapper.findAll('[data-choose-type]').map((choice) => choice.text())).toEqual(['Tous', 'Quêtes', 'Hauts faits', 'Recettes']);
        await wrapper.get('[data-choose-type="achievement"]').trigger('click');
        await flushPromises();

        expect(lastUrl(router.push)).toBe('/admin/expansions?view=search&search=kodo&type=achievement');
        expect(requested().at(-1)).toEqual({ search: 'kodo', type: 'achievement', page: 1 });
        expect(wrapper.get('[data-choose-type="achievement"]').attributes('aria-pressed')).toBe('true');
    });

    it('turns the page in the address, then gives the same list back on return', async () => {
        axios.get.mockImplementation((_, { params }) => Promise.resolve(answer([quest({ id: params.page })], { total: 51, page: params.page, pageCount: 2 })));
        await mountSearch({ search: 'kodo' });

        await wrapper.get('[aria-label="Page 2"]').trigger('click');
        await flushPromises();
        expect(lastUrl(router.push)).toBe('/admin/expansions?view=search&search=kodo&page=2');
        expect(rows()[0].text()).toContain('Quête 2');

        await wrapper.setProps({ address: { search: 'loup', type: 'quest', page: 1 } });
        await flushPromises();

        expect(field().element.value).toBe('loup');
        expect(requested().at(-1)).toEqual({ search: 'loup', type: 'quest', page: 1 });
        expect(rows()[0].text()).toContain('Quête 1');
    });

    it('holds the room of the first answer, then keeps the lines while the next one comes', async () => {
        const first = deferred();
        const second = deferred();
        axios.get.mockReturnValueOnce(first.promise).mockReturnValueOnce(second.promise);
        await mountSearch({ search: 'kodo' });
        expect(wrapper.get('[data-role="loading"]').attributes('aria-busy')).toBe('true');

        first.settle(answer([quest()]));
        await flushPromises();
        expect(wrapper.find('[data-role="loading"]').exists()).toBe(false);
        expect(list().attributes('aria-busy')).toBe('false');

        await type('loup');
        expect(list().attributes('aria-busy')).toBe('true');
        expect(rows()).toHaveLength(1);

        second.settle(answer([recipe()]));
        await flushPromises();
        expect(list().attributes('aria-busy')).toBe('false');
        expect(rows()[0].text()).toContain('Sac en cuir de kodo');
    });

    it('ignores an answer that a later search has overtaken', async () => {
        const slow = deferred();
        axios.get.mockReturnValueOnce(slow.promise).mockResolvedValueOnce(answer([recipe()]));
        await mountSearch({ search: 'kodo' });
        await type('sac');

        slow.settle(answer([quest()]));
        await flushPromises();

        expect(rows().map((row) => row.get('a').text())).toEqual([expect.stringContaining('Sac en cuir de kodo')]);
    });

    it('ignores the answer that arrives once the text is cleared', async () => {
        const slow = deferred();
        axios.get.mockReturnValueOnce(slow.promise);
        await mountSearch({ search: 'kodo' });
        await type('');

        slow.settle(answer([quest()]));
        await flushPromises();

        expect(rows()).toHaveLength(0);
        expect(wrapper.text()).toContain('Cherchez un élément');
    });

    it('offers to clear a search that finds nothing, and puts the cursor back in the field', async () => {
        axios.get.mockResolvedValue(answer([]));
        await mountSearch({ search: 'kodo volant' });
        expect(spaced(wrapper.get('[role="status"]'))).toContain('Aucun élément trouvé Seuls les quêtes, hauts faits et recettes actifs sont cherchés.');

        await button('Effacer la recherche').trigger('click');
        await flushPromises();

        expect(field().element.value).toBe('');
        expect(lastUrl(router.replace)).toBe('/admin/expansions?view=search');
        expect(document.activeElement).toBe(field().element);
        expect(wrapper.text()).toContain('Cherchez un élément');
    });

    it('offers the other types when the chosen one finds nothing', async () => {
        axios.get.mockResolvedValue(answer([]));
        await mountSearch({ search: 'kodo', type: 'recipe' });
        expect(spaced(wrapper.get('[role="status"]'))).toContain('Aucun élément trouvé D’autres types peuvent répondre à cette recherche.');

        await button('Chercher dans tous les types').trigger('click');
        await flushPromises();

        expect(lastUrl(router.push)).toBe('/admin/expansions?view=search&search=kodo');
        expect(document.activeElement).toBe(field().element);
    });

    it('offers to try again after a failure, with the text kept', async () => {
        axios.get.mockRejectedValueOnce(new Error('Network Error'));
        await mountSearch({ search: 'kodo' });

        expect(spaced(wrapper.get('[role="alert"]'))).toContain('La recherche n’a pas abouti Réessayez dans un instant.');
        expect(field().element.value).toBe('kodo');

        await button('Réessayer').trigger('click');
        await flushPromises();

        expect(requested()).toEqual([{ search: 'kodo', type: null, page: 1 }, { search: 'kodo', type: null, page: 1 }]);
        expect(wrapper.find('[role="alert"]').exists()).toBe(false);
        expect(rows()).toHaveLength(1);
    });

    it.each([
        ['results', () => axios.get.mockResolvedValue(answer([quest({ expansion: 99 }), recipe()]))],
        ['no result', () => axios.get.mockResolvedValue(answer([]))],
        ['a failure', () => axios.get.mockRejectedValue(new Error('down'))],
    ])('has no accessibility violation with %s', async (_, prepare) => {
        prepare();
        await mountSearch({ search: 'kodo' });
        vi.useRealTimers();

        await expectNoAxeViolations(wrapper.element);
    });
});
