import { describe, it, expect, vi, beforeEach } from 'vitest';
import { flushPromises } from '@vue/test-utils';

const visit = vi.fn();

vi.mock('@inertiajs/vue3', () => ({
    Head: { name: 'Head', template: '<div><slot /></div>' },
    Link: { name: 'Link', props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { visit: (...args) => visit(...args), reload: vi.fn() },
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
    type: 'quest', id: 25205, name: 'Le loup et le kodo', current: 0, proposed: 3, source: 'blizzard', method: 'client', version: '4.4.2.60895', blizzard: 3, attPatch: null, att: null, arrival: null, wowheadId: 25205, ...overrides,
});

const base = () => ({
    view: 'summary',
    expansionNames: NAMES,
    report: { id: 7, createdAt: '2026-12-29T18:40:00', fingerprint: '3f9a21c8', missingTypes: [], hasSample: true },
    totals: { active: 95237, moved: 5124, proposedUnclassified: 28 },
    summary: null,
    changes: null,
    disagreements: null,
    draenorLegion: null,
    sample: null,
    reclassification: null,
});

const reclassification = (overrides = {}) => ({ refusal: null, importRunning: false, latest: null, canUndo: false, ...overrides });

const figures = (overrides = {}) => ({
    active: 0, unchanged: 0, moved: 0, firstDated: 0, unclassified: 0, invalid: 0, proposedUnclassified: 0, ...overrides,
});

const onSummary = () => ({
    ...base(),
    reclassification: reclassification(),
    summary: {
        types: [
            { type: 'quest', ...figures({ active: 22148, unchanged: 14587, moved: 4037, unclassified: 3519, invalid: 5, proposedUnclassified: 3520 }) },
            { type: 'achievement', ...figures({ active: 8706, unchanged: 3000 }) },
            { type: 'appearance', ...figures({ active: 49464, firstDated: 48817, unclassified: 647, proposedUnclassified: 647 }) },
            { type: 'mount', ...figures({ active: 1687 }) },
            { type: 'pet', ...figures({ active: 2190 }) },
            { type: 'recipe', ...figures({ active: 11042, unchanged: 11042 }) },
        ],
        whole: figures({ active: 95237, unchanged: 28629, moved: 4791, firstDated: 56064, unclassified: 5747, invalid: 5, proposedUnclassified: 5748 }),
        type: 'quest',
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
        type: null, nature: 'moved', from: null, to: null,
        natures: { moved: 4041, invalid: 5, unclassified: 3520, off_tier: 770 },
        fromValues: [...KNOWN, '-3'],
        toValues: [...KNOWN, '99'],
        moves: [{ type: 'quest', from: 0, to: 3, elements: 2104 }, { type: 'quest', from: 10, to: 11, elements: 526 }],
        items: [item()],
        total: 4041, page: 2, pageCount: 81, perPage: 50,
        ...overrides,
    },
});

const withoutReport = (overrides = {}) => ({
    ...base(),
    report: null,
    totals: null,
    reclassification: reclassification({ refusal: { reason: 'report_missing', file: null } }),
    ...overrides,
});

const mountPage = (props = onSummary()) => mountWithPlugins(AdminExpansionsPage, { props });
const produceButton = (wrapper) => wrapper.get('[data-action="produce"]');
const tabNamed = (wrapper, name) => wrapper.findAll('[role="tab"]').find((tab) => tab.text() === name);
// The texts of an element, one space between two of them whatever the markup.
const spaced = (wrapper) => {
    const walker = document.createTreeWalker(wrapper.element, NodeFilter.SHOW_TEXT);
    const texts = [];

    while (walker.nextNode()) {
        texts.push(walker.currentNode.textContent);
    }

    return texts.join(' ').replace(/\s+/g, ' ').trim();
};
const visitedUrl = () => visit.mock.calls.at(-1)[0];

const paging = (overrides = {}) => ({ total: 1, page: 1, pageCount: 1, perPage: 50, ...overrides });

const onDisagreements = (overrides = {}) => ({
    ...base(),
    view: 'disagreements',
    disagreements: {
        type: null,
        counts: { quest: 89, achievement: 322, appearance: 3703, mount: 79, pet: 0, recipe: 159 },
        items: [
            item({ proposed: 2, blizzard: 2, version: '3.4.5.63697', attPatch: 40003, att: 3 }),
            item({ type: 'recipe', id: 100, name: 'Sabre', proposed: 0, source: 'tier', blizzard: 7, version: '8.0.1.26926', attPatch: 90001, att: 8, wowheadId: 3000 }),
        ],
        ...paging({ total: 4352, pageCount: 88 }),
        ...overrides,
    },
});

const compared = (id, att, byIdentifier, settled = { proposed: att, source: 'att' }) => item({ type: 'achievement', id, name: `Haut fait ${id}`, ...settled, method: 'silent_category', attPatch: att === null ? null : (att + 1) * 10000 + 3, att, blizzard: null, byIdentifier, isSame: att === byIdentifier });

const onDraenorLegion = (overrides = {}) => ({
    ...base(),
    view: 'draenor-legion',
    draenorLegion: {
        scope: 'different',
        counts: { same: 684, other: 12, neither: 11 },
        items: [compared(10397, 6, 5), compared(10398, 6, 6), compared(10401, null, 6, { proposed: 6, source: 'identifier_order' }), compared(11162, 9, 6, { proposed: 6, source: 'identifier_order' })],
        ...paging({ total: 23 }),
        ...overrides,
    },
});

const SAMPLED = ['quest', 'achievement', 'appearance', 'mount', 'pet', 'recipe'];
const sampled = SAMPLED.flatMap((type) => Array.from({ length: 10 }, (_, index) => ({
    type, id: index + 1, name: `${type} ${index + 1}`, proposed: 3, source: type === 'recipe' ? 'tier' : 'att', method: null, version: null, attPatch: 40003, wowheadId: index + 1,
})));

const onSample = (overrides = {}) => ({ ...base(), view: 'sample', sample: { type: 'quest', items: sampled, ...overrides } });

beforeEach(() => {
    vi.clearAllMocks();
    localStorage.clear();
});

describe('AdminExpansionsPage', () => {
    it('gives the date of the report and its evidence, and offers a new one', async () => {
        const wrapper = await mountPage();

        expect(wrapper.get('h1').text()).toBe('Extensions');
        expect(wrapper.get('[data-role="produced"]').text()).toBe('Produit le 29/12/2026 à 18:40 · preuves 3f9a21c8');
        expect(produceButton(wrapper).text()).toBe('Produire un nouveau rapport');
    });

    it('leads with the share that is proved, the share that is not and what would move', async () => {
        const tiles = (await mountPage()).findAll('[data-tile]').map(spaced);

        expect(tiles).toEqual([
            'Origine vérifiable 99,97 % objectif : 99 %',
            'Non classés 0,03 % 28 éléments · arrêt au-delà de 1 %',
            'Changeraient d’extension 5 124 sur 95 237 éléments actifs',
        ]);
    });

    it.each([
        [2, 'Objectif non tenu', 'Arrêt', true],
        [1, 'objectif : 99 %', 'arrêt au-delà de 1 %', false],
    ])('with %i unclassified out of 100, says « %s » and « %s »', async (proposedUnclassified, verifiable, unclassified, isStop) => {
        const props = onSummary();
        props.totals = { active: 100, moved: 0, proposedUnclassified };
        const notes = (await mountPage(props)).findAll('[data-stat-note]');

        expect(spaced(notes[0])).toContain(verifiable);
        expect(spaced(notes[1])).toContain(unclassified);
        expect(notes.slice(0, 2).map((note) => note.classes().includes('text-danger'))).toEqual([isStop, isStop]);
    });

    it('no longer calls the report partial', async () => {
        expect((await mountPage()).text()).not.toContain('Rapport partiel');
    });

    it('offers the six tabs, the search last', async () => {
        expect((await mountPage()).findAll('[role="tab"]').map((tab) => tab.text())).toEqual(['Synthèse', 'Écarts', 'Désaccords', 'Draenor ou Légion', 'Échantillon', 'Recherche']);
    });

    it('sums each type and the whole base up by nature, then a type by expansion before and after', async () => {
        const wrapper = await mountPage();
        const cells = (row) => row.findAll('th, td').map((cell) => cell.text().replace(/\s/g, ' '));

        expect(cells(wrapper.get('[data-type="quest"]'))).toEqual(['Quêtes', '22 148', '14 587', '4 037', '0', '3 519 (15,90 %)', '5', '84,10 %']);

        expect(wrapper.findAll('[data-type]').map((row) => row.get('th').text())).toEqual([
            'Quêtes', 'Hauts faits', 'Garde-robe', 'Montures', 'Mascottes', 'Recettes', 'Base entière',
        ]);
        expect(cells(wrapper.get('[data-type="whole"]'))).toEqual(['Base entière', '95 237', '28 629', '4 791', '56 064', '5 747 (6,04 %)', '5', '93,96 %']);

        const rows = wrapper.findAll('[data-expansion]').map((row) => cells(row).slice(0, 4));

        expect(rows).toEqual([
            ['Classic', '4 173', '1 000', '−3 173'],
            ['Cataclysm', '1 467', '3 672', '+2 205'],
            ['Non classé', '0', '3 520', '+3 520'],
            ['Invalide (−3)', '5', '0', '−5'],
        ]);
    });

    it('shows the expansions of the type chosen, by its address', async () => {
        const wrapper = await mountPage();
        const chip = (type) => wrapper.get(`[data-choose-type="${type}"]`);

        expect(chip('quest').attributes('aria-pressed')).toBe('true');
        expect(chip('mount').attributes('aria-pressed')).toBe('false');

        await chip('mount').trigger('click');
        expect(visitedUrl()).toBe('/admin/expansions?type=mount');

        await chip('quest').trigger('click');
        expect(visitedUrl()).toBe('/admin/expansions');
    });

    it('says what an older report does not hold, and only then', async () => {
        const older = onSummary();
        older.report.missingTypes = ['achievement', 'appearance', 'mount', 'pet', 'recipe'];
        older.summary.types = older.summary.types.slice(0, 1);
        const message = 'Ce rapport ne contient pas ces données. Produisez-en un nouveau.';

        const summary = await mountPage(older);
        expect(summary.get('[data-type="mount"]').text()).toContain('Absent de ce rapport');
        expect(summary.findAll('[data-expansion]')).toHaveLength(4);

        older.summary.type = 'mount';
        const chosen = await mountPage(older);
        expect(chosen.text()).toContain(message);
        expect(chosen.findAll('[data-expansion]')).toHaveLength(0);

        const list = onChanges({ type: 'mount', items: [], total: 0, page: 1, pageCount: 1 });
        list.report.missingTypes = older.report.missingTypes;
        const listPage = await mountPage(list);
        expect(listPage.text()).toContain(message);
        expect(listPage.text()).not.toContain('Aucun élément');

        expect((await mountPage()).text()).not.toContain('Absent de ce rapport');
    });

    it('searches an element even without a report', async () => {
        const wrapper = await mountPage(withoutReport({ view: 'search', originSearch: { search: '', type: null, page: 1 } }));

        expect(wrapper.text()).toContain('Extension et origine d’un élément');
        expect(wrapper.text()).not.toContain('Aucun rapport produit');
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
        expect(first.text().replace(/\s/g, ' ')).toContain('Quêtes · Classic → Cataclysm');
        await first.trigger('click');
        expect(visitedUrl()).toBe('/admin/expansions?view=changes&type=quest&from=0&to=3');

        const filtered = await mountPage(onChanges({ type: 'quest', from: '0', to: '3', total: 2104 }));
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
            ['Déplacés', '4 041'], ['Invalides', '5'], ['Non classés', '3 520'], ['Recettes arrivées hors de leur palier', '770'],
        ]);
        expect(select('Extension actuelle').props('options').at(-1).label).toBe('Invalide (−3)');

        select('Extension proposée').vm.$emit('update:modelValue', '3');
        expect(visitedUrl()).toBe('/admin/expansions?view=changes&from=0&to=3');

        select('Extension actuelle').vm.$emit('update:modelValue', 'all');
        expect(visitedUrl()).toBe('/admin/expansions?view=changes');

        select('Nature').vm.$emit('update:modelValue', 'invalid');
        expect(visitedUrl()).toBe('/admin/expansions?view=changes&nature=invalid&from=0');
    });

    it('keeps one type, and tells a move from the same one of another type', async () => {
        const moves = [{ type: 'quest', from: 0, to: 3, elements: 9 }, { type: 'achievement', from: 0, to: 3, elements: 4 }];
        const wrapper = await mountPage(onChanges({ type: 'achievement', from: '0', to: '3', moves }));
        const type = wrapper.findAllComponents({ name: 'Select' }).find((candidate) => candidate.props('label') === 'Type');

        expect(wrapper.findAll('[data-move]').map((move) => move.attributes('aria-pressed'))).toEqual(['false', 'true']);
        expect(type.props('modelValue')).toBe('achievement');
        expect(type.props('options').map(({ label }) => label)).toEqual([
            'Tous les types', 'Quêtes', 'Hauts faits', 'Garde-robe', 'Montures', 'Mascottes', 'Recettes',
        ]);

        type.vm.$emit('update:modelValue', 'pet');
        expect(visitedUrl()).toBe('/admin/expansions?view=changes&type=pet&from=0&to=3');

        type.vm.$emit('update:modelValue', 'all');
        expect(visitedUrl()).toBe('/admin/expansions?view=changes&from=0&to=3');
    });

    it('shows when the recipes outside their tier arrived, and locks the type on them', async () => {
        const select = (wrapper, label) => wrapper.findAllComponents({ name: 'Select' }).find((candidate) => candidate.props('label') === label);
        const idle = await mountPage(onChanges({ type: 'quest' }));

        expect(select(idle, 'Type').props('disabled')).toBe(false);
        expect(idle.findAll('thead th').map((cell) => cell.text())).toEqual(['Élément', 'Actuelle', 'Proposée', 'Origine']);
        select(idle, 'Nature').vm.$emit('update:modelValue', 'off_tier');
        expect(visitedUrl()).toBe('/admin/expansions?view=changes&nature=off_tier');

        const recipe = item({ type: 'recipe', id: 100, name: 'Heaume en cuivre', proposed: 0, source: 'tier', version: '10.0.0.46181', arrival: 9, wowheadId: 3000 });
        const wrapper = await mountPage(onChanges({ type: 'recipe', nature: 'off_tier', items: [recipe] }));

        expect(select(wrapper, 'Type').props()).toMatchObject({ modelValue: 'recipe', disabled: true });
        expect(wrapper.findAll('thead th').map((cell) => cell.text())).toEqual(['Élément', 'Actuelle', 'Proposée', 'Arrivée dans le jeu', 'Origine']);
        expect(wrapper.findAll('tbody td').map((cell) => cell.text()).slice(1)).toEqual(['Classic', 'Classic', 'Dragonflight', 'Palier de métier']);
        expect(wrapper.get('li dl').text()).toContain('Arrivée dans le jeuDragonflight');
        expect(wrapper.get('tbody a').attributes('href')).toBe('https://www.wowhead.com/fr/spell=3000');
        expect(wrapper.get('tbody tr').text()).toContain('Recette 100');
    });

    it('forgets the locked type when it leaves the recipes outside their tier, or filters them', async () => {
        const wrapper = await mountPage(onChanges({ type: 'recipe', nature: 'off_tier' }));
        const select = (label) => wrapper.findAllComponents({ name: 'Select' }).find((candidate) => candidate.props('label') === label);

        select('Nature').vm.$emit('update:modelValue', 'moved');
        expect(visitedUrl()).toBe('/admin/expansions?view=changes');

        select('Extension proposée').vm.$emit('update:modelValue', '3');
        expect(visitedUrl()).toBe('/admin/expansions?view=changes&nature=off_tier&to=3');
    });

    it('keeps the name readable when Wowhead paints the link with a quality colour', async () => {
        const link = (await mountPage(onChanges())).get('tbody a');

        expect(link.classes()).not.toContain('text-accent');
        expect(link.get('span').classes()).toContain('text-accent');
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
        expect(wrapper.findAll('[data-tile]')).toHaveLength(0);
    });

    it.each(['summary', 'changes', 'disagreements', 'draenor-legion', 'sample'])('keeps the tabs without a report, each with the way to produce one: %s', async (view) => {
        const wrapper = await mountPage(withoutReport({ view, ...(view === 'summary' ? {} : { reclassification: null }) }));

        expect(wrapper.findAll('[role="tab"]')).toHaveLength(6);
        expect(wrapper.get('[role="tabpanel"][data-state="active"]').text()).toContain('Aucun rapport produit');
        expect(wrapper.findAll('[data-action="produce"]')).toHaveLength(1);
        expect(wrapper.find('[data-action="reclassify"]').exists()).toBe(view === 'summary');
    });

    it('opens the summary with the reclassification', async () => {
        const wrapper = await mountPage();

        expect(wrapper.findAll('h2').map((heading) => heading.text())).toEqual(['Reclassement', 'Par type', 'Par extension, avant et après']);
        expect((await mountPage(onChanges())).text()).not.toContain('Appliquer le reclassement');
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

    it.each([
        ['the summary', onSummary()], ['the changes', onChanges()], ['the disagreements', onDisagreements()],
        ['Draenor or Legion', onDraenorLegion()], ['the sample', onSample()], ['no report', withoutReport()],
    ])(
        'shows no accessibility violation that axe can detect on %s',
        async (_, props) => {
            await expectNoAxeViolations((await mountPage(props)).element);
        },
    );

    it('puts the two dates of a disagreement side by side, each with its proof', async () => {
        const wrapper = await mountPage(onDisagreements());
        const cells = (index) => wrapper.findAll('tbody tr')[index].findAll('td').slice(1).map(spaced);

        expect(wrapper.findAll('thead th').map((cell) => cell.text())).toEqual(['Élément', 'D’après Blizzard', 'D’après ATT', 'Proposée']);
        expect(cells(0)).toEqual(['Wrath of the Lich King premier client 3.4.5', 'Cataclysm patch 4.0.3', 'Wrath of the Lich King']);
        expect(cells(1)).toEqual(['Battle for Azeroth premier client 8.0.1', 'Shadowlands patch 9.0.1', 'Classic']);
        expect(wrapper.text()).toContain('Blizzard et AllTheThings (ATT) ne donnent pas la même extension. Blizzard l’emporte ; une recette reste à son palier.');
        expect(wrapper.get('[role="status"]').text().replace(/\s/g, ' ')).toBe('4 352 éléments, 50 par page');
    });

    it('keeps the disagreements of one type, by its address', async () => {
        const wrapper = await mountPage(onDisagreements({ type: 'mount' }));
        const chips = wrapper.findAll('[data-choose-type]');

        expect(chips.map((chip) => chip.text().replace(/\s+/g, ' '))).toEqual(['Tous 4 352', 'Quêtes 89', 'Hauts faits 322', 'Garde-robe 3 703', 'Montures 79', 'Mascottes 0', 'Recettes 159']);
        expect(chips.map((chip) => chip.attributes('aria-pressed'))).toEqual(['false', 'false', 'false', 'false', 'true', 'false', 'false']);

        await chips[6].trigger('click');
        expect(visitedUrl()).toBe('/admin/expansions?view=disagreements&type=recipe');
        await chips[0].trigger('click');
        expect(visitedUrl()).toBe('/admin/expansions?view=disagreements');
        await wrapper.get('button[aria-label="Page 2"]').trigger('click');
        expect(visitedUrl()).toBe('/admin/expansions?view=disagreements&type=mount&page=2');
    });

    it('compares the two answers on the achievements between Draenor and Legion', async () => {
        const wrapper = await mountPage(onDraenorLegion());
        const rows = wrapper.findAll('tbody tr').map((row) => row.findAll('td').slice(1).map(spaced));

        expect(wrapper.text().replace(/\s/g, ' ')).toContain('Blizzard situe ces 707 hauts faits dans l’une des deux extensions, sans dire laquelle. L’ordre des identifiants place Draenor avant 10398 et Légion à partir de 10398.');
        expect(wrapper.findAll('thead th').map((heading) => heading.text())).toEqual(['Élément', 'D’après ATT', 'D’après l’identifiant', 'Réponse', 'Proposée']);
        expect(rows).toEqual([
            ['Legion patch 7.0.3', 'Warlords of Draenor', 'Différent', 'Legion ATT · patch 7.0.3'],
            ['Legion patch 7.0.3', 'Legion', 'Même réponse', 'Legion ATT · patch 7.0.3'],
            ['aucune date', 'Legion', 'Différent', 'Legion Ordre des identifiants'],
            ['Dragonflight patch 10.0.3', 'Legion', 'Différent', 'Legion Ordre des identifiants'],
        ]);
        expect(wrapper.findAll('[data-answer]').map(spaced)).toEqual([
            'Même réponse 684', 'ATT dit l’autre extension 12', 'ATT ne dit ni Draenor ni Légion 11',
        ]);

        const [different, all] = wrapper.findAll('[data-scope]');
        expect([different.text(), all.text()].map((text) => text.replace(/\s+/g, ' '))).toEqual(['Réponses différentes 23', 'Tous 707']);
        expect([different, all].map((chip) => chip.attributes('aria-pressed'))).toEqual(['true', 'false']);
        await all.trigger('click');
        expect(visitedUrl()).toBe('/admin/expansions?view=draenor-legion&scope=all');
    });

    it('says when a tab has nothing to show, without any action', async () => {
        const nothing = { items: [], total: 0 };

        for (const props of [onDisagreements(nothing), onDraenorLegion(nothing), onSample({ type: 'pet', items: sampled.slice(0, 10) })]) {
            const wrapper = await mountPage(props);

            expect(wrapper.text()).toContain('Aucun élément');
            expect(wrapper.findAll('tbody tr')).toHaveLength(0);
        }
    });

    it('says that no achievement is left between Draenor and Legion, and keeps the title alone', async () => {
        const wrapper = await mountPage(onDraenorLegion({ items: [], total: 0, counts: { same: 0, other: 0, neither: 0 } }));
        const panel = wrapper.get('[role="tabpanel"][data-state="active"]');

        expect(panel.get('h2').text()).toBe('Draenor ou Légion ?');
        expect(spaced(panel)).toBe('Draenor ou Légion ? Plus aucun haut fait à départager Cet onglet compare les hauts faits que le site laisse « non classés ». Le reclassement leur a donné une extension.');
        expect(panel.findAll('[data-answer], [data-scope], [role="status"]')).toHaveLength(0);
    });

    it('says that an older report holds neither ATT nor a sample', async () => {
        for (const props of [onDisagreements({ items: [] }), onDraenorLegion({ items: [] }), onSample({ items: [] })]) {
            props.report.hasSample = false;
            const wrapper = await mountPage(props);

            expect(wrapper.text()).toContain('Ce rapport ne contient pas ces données. Produisez-en un nouveau.');
            expect(wrapper.findAll('[data-choose-type], [data-scope], [data-action="copy"]')).toHaveLength(0);
        }
    });

    describe('sample', () => {
        const rowOf = (wrapper, index) => wrapper.findAll('tbody tr')[index];
        const give = (wrapper, index, answer) => rowOf(wrapper, index).get(`[data-answer-as="${answer}"]`).trigger('click');
        const bar = (wrapper) => wrapper.findAll('[data-role="verdict"] [role="status"] p').map((line) => line.text()).join(' ');
        const answers = (count, wrong) => Object.fromEntries(sampled.slice(0, count).map(({ type, id }, index) => [`${type}:${id}`, index < wrong ? 'wrong' : 'right']));
        const withAnswers = async (count, wrong, props = onSample()) => {
            localStorage.setItem('wowplanet-expansion-sample:7:2026-12-29T18:40:00', JSON.stringify(answers(count, wrong)));

            return mountPage(props);
        };

        it('asks whether each proposal is right, without the current expansion', async () => {
            const wrapper = await mountPage(onSample());

            expect(wrapper.findAll('thead th').map((cell) => cell.text())).toEqual(['Élément', 'Proposée', 'Origine', 'Est-ce juste ?']);
            expect(wrapper.findAll('tbody tr')).toHaveLength(10);
            expect(rowOf(wrapper, 0).text()).toContain('ATT · patch 4.0.3');
            expect(rowOf(wrapper, 0).get('[role="group"]').attributes('aria-label')).toBe('quest 1');
            expect(wrapper.text()).toContain('Ouvrez la fiche Wowhead, comparez, notez. Au-delà de 2 erreurs, le verdict est l’arrêt.');
            expect(wrapper.text()).not.toContain('palier de métier');
            expect((await mountPage(onSample({ type: 'recipe' }))).text()).toContain('Pour une recette, contrôlez l’extension du palier de métier, pas la date d’ajout.');
        });

        it('keeps an answer, finds it again, then removes it, without telling the server', async () => {
            const wrapper = await mountPage(onSample());
            await give(wrapper, 0, 'right');
            await give(wrapper, 1, 'wrong');

            expect(rowOf(wrapper, 0).get('[data-answer-as="right"]').attributes('aria-pressed')).toBe('true');
            expect(rowOf(wrapper, 0).get('[data-answer-as="right"]').find('svg').exists()).toBe(true);
            expect(rowOf(wrapper, 0).get('[data-answer-as="wrong"]').attributes('aria-pressed')).toBe('false');
            expect(rowOf(wrapper, 0).get('[data-answer-as="wrong"]').find('svg').exists()).toBe(false);
            expect(bar(wrapper)).toBe('2 contrôlés sur 60 · 1 juste, 1 erreur 58 à contrôler');

            const reopened = await mountPage(onSample());
            expect(rowOf(reopened, 1).get('[data-answer-as="wrong"]').attributes('aria-pressed')).toBe('true');
            expect(reopened.get('[data-choose-type="quest"]').text().replace(/\s+/g, ' ')).toBe('Quêtes 2/10');
            await give(reopened, 1, 'wrong');
            expect(bar(reopened)).toBe('1 contrôlé sur 60 · 1 juste, 0 erreur 59 à contrôler');

            expect(axios.post).not.toHaveBeenCalled();
            expect(visit).not.toHaveBeenCalled();
        });

        it('stops at the third error, before the end', async () => {
            const wrapper = await withAnswers(9, 2);
            expect(bar(wrapper)).toContain('51 à contrôler');

            await give(wrapper, 9, 'wrong');
            expect(bar(wrapper)).toContain('Arrêt : plus de 2 erreurs');
            expect(wrapper.get('[data-role="verdict"] .text-danger').text()).toBe('Arrêt : plus de 2 erreurs');
        });

        it('holds once everything is checked with two errors', async () => {
            expect(bar(await withAnswers(60, 2))).toBe('60 contrôlés sur 60 · 58 justes, 2 erreurs Seuil tenu');
        });

        it('shows another type by its address', async () => {
            const wrapper = await mountPage(onSample());

            await wrapper.get('[data-choose-type="pet"]').trigger('click');
            expect(visitedUrl()).toBe('/admin/expansions?view=sample&type=pet');
            await wrapper.get('[data-choose-type="quest"]').trigger('click');
            expect(visitedUrl()).toBe('/admin/expansions?view=sample');
        });

        it('warns above the list when the browser cannot keep the answers', async () => {
            const message = 'Ce navigateur ne garde pas vos réponses : copiez le bilan avant de quitter la page.';
            expect((await mountPage(onSample())).text()).not.toContain(message);

            vi.stubGlobal('localStorage', {
                length: 0,
                getItem: () => null,
                setItem: () => {
                    throw new DOMException('full', 'QuotaExceededError');
                },
            });
            const wrapper = await mountPage(onSample());
            vi.unstubAllGlobals();

            expect(wrapper.text()).toContain(message);
            expect(wrapper.text().indexOf(message)).toBeLessThan(wrapper.text().indexOf('Est-ce juste ?'));
        });

        it('copies the results, at any time', async () => {
            const writeText = vi.fn().mockResolvedValue();
            vi.stubGlobal('navigator', { ...navigator, clipboard: { writeText } });
            const wrapper = await withAnswers(2, 1);

            await wrapper.get('[data-action="copy"]').trigger('click');
            await flushPromises();

            expect(writeText.mock.calls[0][0]).toContain('Contrôle de l’échantillon, rapport du 29/12/2026 à 18:40, preuves 3f9a21c8\n2 contrôlés sur 60 : 1 juste, 1 erreur. 58 à contrôler.');
            expect(writeText.mock.calls[0][0]).toContain('- Quête 1, quest 1, proposé Cataclysm');
            expect(useToastStore().show).toHaveBeenCalledWith({ title: 'Bilan copié', tone: 'success' });
            vi.unstubAllGlobals();
        });

        it.each([
            ['refuses the copy', { writeText: vi.fn().mockRejectedValue(new DOMException('denied', 'NotAllowedError')) }],
            ['has no clipboard', undefined],
        ])('gives the results in a selected field when the browser %s', async (_, clipboard) => {
            vi.stubGlobal('navigator', { ...navigator, clipboard });
            const wrapper = await mountWithPlugins(AdminExpansionsPage, { props: onSample(), attachTo: document.body });

            await wrapper.get('[data-action="copy"]').trigger('click');
            await flushPromises();
            const field = document.querySelector('[role="dialog"] textarea');

            expect(field.readOnly).toBe(true);
            expect(field.value).toContain('0 contrôlé sur 60');
            expect(document.activeElement).toBe(field);
            expect([field.selectionStart, field.selectionEnd]).toEqual([0, field.value.length]);
            expect(useToastStore().show).not.toHaveBeenCalled();
            wrapper.unmount();
            vi.unstubAllGlobals();
        });

        it('asks before producing a report that would erase the answers', async () => {
            axios.post.mockResolvedValue({ data: { id: 8 } });
            localStorage.setItem('wowplanet-expansion-sample:7:2026-12-29T18:40:00', JSON.stringify(answers(20, 0)));
            const wrapper = await mountWithPlugins(AdminExpansionsPage, { props: onSummary(), attachTo: document.body });
            const dialog = () => document.querySelector('[role="dialog"]');
            const button = (label) => [...dialog().querySelectorAll('button')].find((candidate) => candidate.textContent.trim() === label);

            await produceButton(wrapper).trigger('click');
            await flushPromises();
            expect(axios.post).not.toHaveBeenCalled();
            expect(dialog().textContent).toContain('Produire un nouveau rapport ?');
            expect(dialog().textContent).toContain('Il tire un autre échantillon : vos 20 réponses seront effacées. Copiez d’abord le bilan si vous voulez les garder.');

            button('Annuler').click();
            await flushPromises();
            expect(axios.post).not.toHaveBeenCalled();

            await produceButton(wrapper).trigger('click');
            await flushPromises();
            button('Produire et effacer').click();
            await flushPromises();
            expect(axios.post).toHaveBeenCalledOnce();
            wrapper.unmount();
        });
    });
});
