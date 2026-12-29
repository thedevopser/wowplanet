import { describe, it, expect, vi, beforeEach } from 'vitest';
import { flushPromises } from '@vue/test-utils';

const visit = vi.fn();

vi.mock('@inertiajs/vue3', () => ({
    Head: { name: 'Head', template: '<div><slot /></div>' },
    Link: { name: 'Link', props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { visit: (...args) => visit(...args) },
    usePage: () => ({ props: {} }),
}));

import axios from 'axios';
vi.mock('axios');

import { mountWithPlugins } from '../tests/helpers';
import { expectNoAxeViolations } from '../tests/axe';
import { useToastStore } from '../stores/toasts';
import AdminExpansionsPage from './AdminExpansionsPage.vue';

const NAMES = {
    0: 'Classic', 1: 'The Burning Crusade', 2: 'Wrath of the Lich King', 3: 'Cataclysm', 4: 'Mists of Pandaria', 5: 'Warlords of Draenor',
    6: 'Legion', 7: 'Battle for Azeroth', 8: 'Shadowlands', 9: 'Dragonflight', 10: 'The War Within', 11: 'Midnight', 99: 'Non classé',
};
const KNOWN = Array.from({ length: 12 }, (_, index) => String(index));

const item = (overrides = {}) => ({
    type: 'quest', id: 25205, name: 'Le loup et le kodo', current: 0, proposed: 3, source: 'blizzard', method: 'client', version: '4.4.2.60895', ...overrides,
});

const base = () => ({
    view: 'summary',
    expansionNames: NAMES,
    report: { id: 7, createdAt: '2026-12-29T18:40:00', fingerprint: '3f9a21c8' },
    totals: { active: 22148, datedByBlizzard: 18628, moved: 4041, proposedUnclassified: 3520 },
    summary: null,
    changes: null,
});

const onSummary = () => ({
    ...base(),
    summary: {
        types: [{
            type: 'quest', active: 22148, datedByBlizzard: 18628, unchanged: 14587, moved: 4037, firstDated: 0, unclassified: 3519, invalid: 5, proposedUnclassified: 3520,
        }],
        expansions: [
            { expansion: 0, before: 4173, after: 1000 },
            { expansion: 3, before: 1467, after: 3672 },
            { expansion: 99, before: 0, after: 3520 },
            { expansion: -3, before: 5, after: 0 },
        ],
    },
});

const onChanges = (overrides = {}) => ({
    ...base(),
    view: 'changes',
    changes: {
        nature: 'moved', from: null, to: null,
        natures: { moved: 4041, invalid: 5, unclassified: 3520 },
        fromValues: [...KNOWN, '-3'],
        toValues: [...KNOWN, '99'],
        moves: [{ type: 'quest', from: 0, to: 3, elements: 2104 }, { type: 'quest', from: 10, to: 11, elements: 526 }],
        items: [item()],
        total: 4041, page: 2, pageCount: 81, perPage: 50,
        ...overrides,
    },
});

const withoutReport = () => ({ ...base(), report: null, totals: null });

const mountPage = (props = onSummary()) => mountWithPlugins(AdminExpansionsPage, { props });
const produceButton = (wrapper) => wrapper.get('[data-action="produce"]');
const tabNamed = (wrapper, name) => wrapper.findAll('[role="tab"]').find((tab) => tab.text() === name);
const visitedUrl = () => visit.mock.calls.at(-1)[0];

beforeEach(() => vi.clearAllMocks());

describe('AdminExpansionsPage', () => {
    it('gives the date of the report and its evidence, and offers a new one', async () => {
        const wrapper = await mountPage();

        expect(wrapper.get('h1').text()).toBe('Rapport des extensions');
        expect(wrapper.get('[data-role="produced"]').text()).toBe('Produit le 29/12/2026 à 18:40 · preuves 3f9a21c8');
        expect(produceButton(wrapper).text()).toBe('Produire un nouveau rapport');
    });

    it('leads with what Blizzard dates, what would move and what stays unclassified', async () => {
        const tiles = (await mountPage()).findAll('[data-tile]').map((tile) => tile.text().replace(/\s/g, ' '));

        expect(tiles).toHaveLength(3);
        expect(tiles[0]).toContain('Datés par Blizzard');
        expect(tiles[0]).toContain('18 628');
        expect(tiles[0]).toContain('sur 22 148 quêtes');
        expect(tiles[1]).toContain('Déplacés');
        expect(tiles[2]).toContain('3 520');
        expect(tiles[2]).toContain('sans ATT');
    });

    it('warns on every tab that the report still lacks its second source', async () => {
        for (const props of [onSummary(), onChanges()]) {
            const notice = (await mountPage(props)).get('[data-role="partial"]').text().replace(/\s+/g, ' ');

            expect(notice).toContain('Rapport partiel');
            expect(notice).toContain('3 520 quêtes attendent la deuxième source (ATT)');
            expect(notice).toContain('Ne pas s’en servir pour reclasser.');
        }
    });

    it('does not call partial a report that classifies everything, nor an absent one', async () => {
        const complete = onSummary();
        complete.totals.proposedUnclassified = 0;

        expect((await mountPage(complete)).find('[data-role="partial"]').exists()).toBe(false);
        expect((await mountPage(withoutReport())).find('[data-role="partial"]').exists()).toBe(false);
    });

    it('only offers the tabs of what the report holds', async () => {
        expect((await mountPage()).findAll('[role="tab"]').map((tab) => tab.text())).toEqual(['Synthèse', 'Écarts']);
    });

    it('sums the quests up by nature, then by expansion before and after', async () => {
        const wrapper = await mountPage();
        const cells = (row) => row.findAll('th, td').map((cell) => cell.text().replace(/\s/g, ' '));

        expect(cells(wrapper.get('[data-type="quest"]'))).toEqual(['Quêtes', '22 148', '14 587', '4 037', '0', '3 519 (15,90 %)', '5']);

        const rows = wrapper.findAll('[data-expansion]').map((row) => cells(row).slice(0, 4));

        expect(rows).toEqual([
            ['Classic', '4 173', '1 000', '−3 173'],
            ['Cataclysm', '1 467', '3 672', '+2 205'],
            ['Non classé', '0', '3 520', '+3 520'],
            ['Invalide (−3)', '5', '0', '−5'],
        ]);
    });

    it('changes tab by its address, which drops the filters', async () => {
        const wrapper = await mountPage(onChanges({ from: '0' }));

        await tabNamed(wrapper, 'Synthèse').trigger('mousedown', { button: 0 });

        expect(visitedUrl()).toBe('/admin/expansions');
    });

    it('lists a moved quest with its two expansions, its proof and its page on Wowhead', async () => {
        const wrapper = await mountPage(onChanges());
        const row = wrapper.get('tbody tr');

        expect(row.text()).toContain('Quête 25205');
        expect(row.text()).toContain('Classic');
        expect(row.text()).toContain('Cataclysm');
        expect(row.text()).toContain('Blizzard · premier client 4.4.2');

        const link = row.get('a');
        expect(link.attributes()).toMatchObject({ href: 'https://www.wowhead.com/fr/quest=25205', target: '_blank', rel: 'noopener' });
        expect(link.text()).toContain('Le loup et le kodo');
        expect(link.text()).toContain('(nouvel onglet)');
    });

    it('marks an invalid expansion and an unclassified proposal', async () => {
        const wrapper = await mountPage(onChanges({ nature: 'invalid', items: [item({ current: -3, proposed: 99, source: 'none', method: null, version: null })] }));
        const row = wrapper.get('tbody tr');

        expect(row.get('.text-danger').text()).toBe('Invalide (−3)');
        expect(row.get('.text-warning').text()).toBe('Non classé');
        expect(row.text()).toContain('Aucune preuve');
    });

    it('filters the list on a move, and lifts the filter when it is chosen again', async () => {
        const idle = await mountPage(onChanges());
        const first = idle.findAll('[data-move]')[0];

        expect(first.attributes('aria-pressed')).toBe('false');
        expect(first.text().replace(/\s/g, ' ')).toContain('Classic → Cataclysm');
        await first.trigger('click');
        expect(visitedUrl()).toBe('/admin/expansions?view=changes&from=0&to=3');

        const filtered = await mountPage(onChanges({ from: '0', to: '3', total: 2104 }));
        const chosen = filtered.findAll('[data-move]')[0];

        expect(chosen.attributes('aria-pressed')).toBe('true');
        expect(filtered.findAll('[data-move]')[1].attributes('aria-pressed')).toBe('false');
        await chosen.trigger('click');
        expect(visitedUrl()).toBe('/admin/expansions?view=changes');
    });

    it('goes back to the first page when a filter changes, and keeps the others', async () => {
        const wrapper = await mountPage(onChanges({ from: '0' }));
        const select = (label) => wrapper.findAllComponents({ name: 'Select' }).find((candidate) => candidate.props('label') === label);

        expect(select('Nature').props('options').map(({ label, hint }) => [label, hint.replace(/\s/g, ' ')])).toEqual([
            ['Déplacés', '4 041'], ['Invalides', '5'], ['Non classés', '3 520'],
        ]);
        expect(select('Extension actuelle').props('options').at(-1).label).toBe('Invalide (−3)');

        select('Extension proposée').vm.$emit('update:modelValue', '3');
        expect(visitedUrl()).toBe('/admin/expansions?view=changes&from=0&to=3');

        select('Extension actuelle').vm.$emit('update:modelValue', 'all');
        expect(visitedUrl()).toBe('/admin/expansions?view=changes');

        select('Nature').vm.$emit('update:modelValue', 'invalid');
        expect(visitedUrl()).toBe('/admin/expansions?view=changes&nature=invalid&from=0');
    });

    it('turns the page without losing the filters, and says the list is loading', async () => {
        const wrapper = await mountPage(onChanges({ from: '0', to: '3' }));

        await wrapper.get('button[aria-label="Page 3"]').trigger('click');

        expect(visitedUrl()).toBe('/admin/expansions?view=changes&from=0&to=3&page=3');
        const options = visit.mock.calls.at(-1)[1];
        expect(options).toMatchObject({ preserveState: true, preserveScroll: true });

        options.onStart();
        await flushPromises();
        expect(wrapper.get('[data-role="list"]').attributes('aria-busy')).toBe('true');
        expect(wrapper.findAll('tbody tr')).toHaveLength(1);

        options.onFinish();
        await flushPromises();
        expect(wrapper.get('[data-role="list"]').attributes('aria-busy')).toBe('false');
    });

    it('leaves the reader where they are when the page of the list changes', async () => {
        const scroll = vi.spyOn(Element.prototype, 'scrollIntoView').mockImplementation(() => {});
        const wrapper = await mountPage(onChanges());

        await wrapper.setProps(onChanges({ page: 3 }));
        await flushPromises();

        expect(scroll).not.toHaveBeenCalled();
        scroll.mockRestore();
    });

    it('offers to lift the filters when nothing matches them, and only then', async () => {
        const filtered = await mountPage(onChanges({ from: '7', items: [], total: 0, page: 1, pageCount: 1 }));

        expect(filtered.text()).toContain('Aucun élément');
        await filtered.get('[data-action="clear-filters"]').trigger('click');
        expect(visitedUrl()).toBe('/admin/expansions?view=changes');

        const nothingMoved = await mountPage(onChanges({ items: [], moves: [], total: 0, page: 1, pageCount: 1 }));

        expect(nothingMoved.text()).toContain('Aucun élément');
        expect(nothingMoved.find('[data-action="clear-filters"]').exists()).toBe(false);
        expect(nothingMoved.text()).not.toContain('Principaux déplacements');
    });

    it('starts with a single action when no report exists', async () => {
        const wrapper = await mountPage(withoutReport());

        expect(wrapper.text()).toContain('Aucun rapport produit');
        expect(wrapper.findAll('[data-action="produce"]')).toHaveLength(1);
        expect(produceButton(wrapper).text()).toBe('Produire le rapport');
        expect(wrapper.findAll('[data-tile], [role="tab"]')).toHaveLength(0);
    });

    it('keeps the previous report readable while a new one is produced, then shows it on the same tab', async () => {
        let answer;
        axios.post.mockReturnValue(new Promise((resolve) => (answer = resolve)));
        const wrapper = await mountPage(onChanges({ from: '0' }));

        await produceButton(wrapper).trigger('click');

        expect(axios.post).toHaveBeenCalledExactlyOnceWith('/api/admin/expansion-reports');
        expect(produceButton(wrapper).attributes('aria-busy')).toBe('true');
        expect(wrapper.findAll('tbody tr')).toHaveLength(1);

        answer({ data: { id: 8 } });
        await flushPromises();

        const [url, options] = visit.mock.calls.at(-1);
        expect(url).toBe('/admin/expansions?view=changes');

        options.onSuccess();
        options.onFinish();
        await flushPromises();
        expect(useToastStore().show).toHaveBeenCalledWith({ title: 'Rapport produit', tone: 'success' });
        expect(produceButton(wrapper).attributes('aria-busy')).toBeUndefined();
    });

    it.each([
        ['a running import', { response: { status: 409, data: {} } }, 'Un import est en cours. Le rapport se produit une fois l’import terminé.'],
        ['a broken file', { response: { status: 422, data: { file: 'database/data/expansion-evidence/blizzard/quest.csv' } } }, 'database/data/expansion-evidence/blizzard/quest.csv'],
        ['a server error', { response: { status: 500, data: { message: 'SQLSTATE' } } }, 'Rapport non produit. Réessayez dans un instant.'],
        ['a cut network', new Error('Network Error'), 'Rapport non produit. Réessayez dans un instant.'],
    ])('explains a refusal caused by %s and keeps the previous report', async (_, failure, message) => {
        axios.post.mockRejectedValue(failure);
        const wrapper = await mountPage();

        await produceButton(wrapper).trigger('click');
        await flushPromises();

        const alert = wrapper.get('[role="alert"]');
        expect(alert.text()).toContain(message);
        expect(alert.text()).toContain('Le rapport affiché reste le dernier produit.');
        expect(alert.text()).not.toContain('SQLSTATE');
        expect(wrapper.find('[data-type="quest"]').exists()).toBe(true);
        expect(produceButton(wrapper).attributes('disabled')).toBeUndefined();
        expect(visit).not.toHaveBeenCalled();
    });

    it('does not speak of a previous report when there is none', async () => {
        axios.post.mockRejectedValue({ response: { status: 409, data: {} } });
        const wrapper = await mountPage(withoutReport());

        await produceButton(wrapper).trigger('click');
        await flushPromises();

        expect(wrapper.get('[role="alert"]').text()).not.toContain('Le rapport affiché');
        expect(wrapper.text()).toContain('Aucun rapport produit');
    });

    it.each([['the summary', onSummary()], ['the changes', onChanges()], ['no report', withoutReport()]])(
        'shows no accessibility violation that axe can detect on %s',
        async (_, props) => {
            await expectNoAxeViolations((await mountPage(props)).element);
        },
    );
});
