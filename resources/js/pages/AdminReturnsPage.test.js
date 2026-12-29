import { describe, it, expect, vi, beforeEach } from 'vitest';

const reload = vi.fn();

vi.mock('@inertiajs/vue3', () => ({
    Head: { name: 'Head', template: '<div><slot /></div>' },
    Link: { name: 'Link', props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { reload: (...args) => reload(...args) },
}));

import { mountWithPlugins } from '../tests/helpers';
import { expectNoAxeViolations } from '../tests/axe';
import AdminReturnsPage from './AdminReturnsPage.vue';

const objective = (key, lastComplete) => ({
    key,
    thresholds: { passable: 5, good: 12 },
    baseline: null,
    months: [
        { month: '2027-03', status: 'complete', value: 7, reached: 'passable', partialWindow: false },
        { month: '2027-04', status: 'current', value: 99, reached: 'good', partialWindow: false },
    ],
    lastComplete,
});

const ready = (...lastCompletes) => ({
    state: 'ready',
    measuredSince: '2027-02',
    currentMonth: '2027-04',
    lastCompleteMonth: '2027-03',
    objectives: ['okr1', 'okr2', 'okr3'].map((key, index) => objective(key, lastCompletes[index])),
    milestones: [],
});

const measured = () => ready({ value: 7, delta: 2 }, { value: 53, delta: -4 }, { value: 6, delta: null });

const mountPage = (returns = measured()) => mountWithPlugins(AdminReturnsPage, { props: { returns } });

const tiles = (wrapper) => wrapper.findAll('[data-tile]');

beforeEach(() => vi.clearAllMocks());

describe('AdminReturnsPage', () => {
    it('announces the page and what it leaves out', async () => {
        const wrapper = await mountPage();

        expect(wrapper.get('h1').text()).toBe('Retours des joueurs');
        expect(wrapper.text()).toContain('hors compte administrateur');
    });

    it('gives the last complete month of each objective, never the running one', async () => {
        const wrapper = await mountPage();

        expect(tiles(wrapper).map((tile) => tile.get('dt').text())).toEqual(['Comptes qui reviennent', 'Comptes actifs', 'Connexions depuis la base']);
        expect(tiles(wrapper).map((tile) => tile.get('[data-stat-value]').text())).toEqual(['7', '53', '6']);
        expect(tiles(wrapper)[0].text()).toContain('mars 2027, dernier mois complet');
    });

    it('signs the variation, and leaves it out without a month to compare with', async () => {
        const [first, second, third] = tiles(await mountPage());

        expect(first.get('[data-stat-delta]').text()).toContain('+2');
        expect(second.get('[data-stat-delta]').text()).toContain('−4');
        expect(third.find('[data-stat-delta]').exists()).toBe(false);
    });

    it('leaves the tiles out until a month is complete, and keeps the objectives', async () => {
        const wrapper = await mountPage(ready(null, null, null));

        expect(tiles(wrapper)).toHaveLength(0);
        expect(wrapper.find('[data-role="tiles"]').exists()).toBe(false);
        expect(wrapper.findAll('[data-objective]')).toHaveLength(3);
    });

    it('marks the same milestones on every objective', async () => {
        const wrapper = await mountPage({ ...measured(), milestones: [{ month: '2027-04', label: 'admin.returns.milestone.missing' }] });

        expect(wrapper.findAll('[data-objective] [data-milestone]')).toHaveLength(3);
    });

    it('only says that nothing is measured yet before the first visit', async () => {
        const wrapper = await mountPage({ state: 'empty' });

        expect(wrapper.text()).toContain('Pas encore de mesure');
        expect(tiles(wrapper)).toHaveLength(0);
        expect(wrapper.findAll('[data-objective]')).toHaveLength(0);
    });

    it('offers to try again when the figures are unavailable', async () => {
        const wrapper = await mountPage({ state: 'unavailable' });

        expect(wrapper.get('[role="alert"]').text()).toContain('Les chiffres des retours n’ont pas pu être calculés.');
        expect(wrapper.findAll('[data-objective]')).toHaveLength(0);

        await wrapper.get('[role="alert"] button').trigger('click');

        expect(reload).toHaveBeenCalledOnce();
    });

    it.each([['measured', measured()], ['empty', { state: 'empty' }], ['unavailable', { state: 'unavailable' }]])(
        'shows no accessibility violation that axe can detect when %s',
        async (_, returns) => {
            const wrapper = await mountPage(returns);

            await expectNoAxeViolations(wrapper.element);
        },
    );
});
