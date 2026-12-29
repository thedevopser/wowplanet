import { describe, it, expect } from 'vitest';
import { mountWithPlugins } from '../../tests/helpers';
import { expectNoAxeViolations } from '../../tests/axe';
import MonthlyColumnsChart from './MonthlyColumnsChart.vue';

const MONTHS = ['2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12', '2027-01', '2027-02', '2027-03', '2027-04'];

const monthsOf = (...values) => MONTHS.map((month, index) => {
    const value = values[index];
    const status = value === null ? 'unmeasured' : index === MONTHS.length - 1 ? 'current' : 'complete';

    return { month, status, value, reached: null, partialWindow: false };
});

const MEASURED = monthsOf(2, 3, 1, 4, 3, 5, 4, 6, 7, 18, 0, 4);
const LAUNCH = monthsOf(...Array(11).fill(null), 1);

const missing = (month) => ({ month, label: 'admin.returns.milestone.missing' });
const lastVisit = (month) => ({ month, label: 'admin.returns.milestone.last_visit' });

const mountChart = (props = {}, options = {}) => mountWithPlugins(MonthlyColumnsChart, {
    props: { title: 'Comptes qui reviennent', months: MEASURED, thresholds: { passable: 5, good: 12 }, baseline: null, milestones: [], ...props },
    ...options,
});

const texts = (wrapper, selector) => wrapper.findAll(selector).map((element) => element.text());
const slotOf = (wrapper, month) => wrapper.get(`[data-month="${month}"]`);
const labelOf = (wrapper) => wrapper.get('svg').attributes('aria-label');
const height = (slot) => Number(slot.get('[data-column]').attributes('height'));

describe('MonthlyColumnsChart', () => {
    it('gives each month its place, the oldest on the left, with its value written', async () => {
        const wrapper = await mountChart();
        const positions = wrapper.findAll('[data-column]').map((column) => Number.parseFloat(column.attributes('x')));

        expect(wrapper.findAll('[data-month]').map((slot) => slot.attributes('data-month'))).toEqual(MONTHS);
        expect(positions).toEqual(positions.toSorted((first, second) => first - second));
        expect(texts(wrapper, '[data-value]')).toEqual(['2', '3', '1', '4', '3', '5', '4', '6', '7', '18', '0', '4']);
    });

    it('names the months in three letters, and the year where it starts', async () => {
        const wrapper = await mountChart();

        expect(texts(wrapper, '[data-month-label]')).toEqual(['mai', 'jun', 'jul', 'aoû', 'sep', 'oct', 'nov', 'déc', 'jan', 'fév', 'mar', 'avr']);
        expect(wrapper.findAll('[data-year]')).toHaveLength(2);
        expect(slotOf(wrapper, '2026-05').get('[data-year]').text()).toBe('2026');
        expect(slotOf(wrapper, '2027-01').get('[data-year]').text()).toBe('2027');
    });

    it('draws columns in proportion of their value, on a graduated axis', async () => {
        const wrapper = await mountChart();

        expect(height(slotOf(wrapper, '2026-08')) / height(slotOf(wrapper, '2026-05'))).toBeCloseTo(2);
        expect(texts(wrapper, '[data-tick]')).toEqual(['0', '10', '20']);
    });

    it('keeps a visible stub under a zero, and nothing where nothing was measured', async () => {
        expect(height(slotOf(await mountChart(), '2027-03'))).toBe(2);

        const wrapper = await mountChart({ months: LAUNCH });

        expect(wrapper.findAll('[data-month]')).toHaveLength(12);
        expect(wrapper.findAll('[data-column]')).toHaveLength(1);
        expect(texts(wrapper, '[data-value]')).toEqual(['1']);
    });

    it('hatches the running month alone and says it is running', async () => {
        const wrapper = await mountChart();
        const pattern = wrapper.get('pattern').attributes('id');
        const hatched = wrapper.findAll('[data-column]').filter((column) => column.attributes('fill') === `url(#${pattern})`);

        expect(hatched).toHaveLength(1);
        expect(slotOf(wrapper, '2027-04').get('[data-column]').attributes('fill')).toBe(`url(#${pattern})`);
        expect(slotOf(wrapper, '2027-04').text()).toContain('en cours');
        expect(wrapper.text().split('en cours')).toHaveLength(2);
    });

    it('draws the thresholds as dashed lines with their name and value', async () => {
        const wrapper = await mountChart();

        expect(texts(wrapper, '[data-line-label]')).toEqual(['Passable 5', 'Bon 12']);
        expect(wrapper.findAll('[data-line] line').every((line) => line.attributes('stroke-dasharray'))).toBe(true);
    });

    it('repeats their names inside the chart on a phone, where the margin is too narrow', async () => {
        const wrapper = await mountChart();

        expect(texts(wrapper, '[data-line-caption]')).toEqual(['Passable 5', 'Bon 12']);
        expect(wrapper.findAll('[data-line-caption]').every((caption) => caption.classes().includes('sm:hidden'))).toBe(true);
        expect(wrapper.findAll('[data-line-label]').every((label) => label.classes().includes('max-sm:hidden'))).toBe(true);
    });

    it('keeps the years apart when the second month starts one', async () => {
        const months = ['2026-12', '2027-01', '2027-02'].map((month) => ({ ...MEASURED[0], month }));
        const years = (await mountChart({ months })).findAll('[data-year]');

        expect(years.map((year) => [year.text(), year.attributes('text-anchor')])).toEqual([['2026', 'end'], ['2027', 'start']]);
    });

    it('adds the baseline when the objective has one', async () => {
        const wrapper = await mountChart({ thresholds: { passable: 50, good: 65 }, baseline: { value: 42, on: '2026-12-26' } });

        expect(texts(wrapper, '[data-line-label]')).toEqual(['Passable 50', 'Bon 65', 'Référence 42 (26/12/2026)']);
        expect(texts(wrapper, '[data-line-caption]')).toEqual(['Passable 50', 'Bon 65', 'Référence 42']);
    });

    it('writes the names over every line, so that none is struck through', async () => {
        const drawing = (await mountChart()).get('svg').element;
        const lastLine = [...drawing.querySelectorAll('[data-line] line')].at(-1);
        const firstCaption = drawing.querySelector('[data-line-caption]');

        expect(lastLine.compareDocumentPosition(firstCaption) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    });

    it.each([
        ['on the line of the years when it is free', ['2026-09', '2026-10', '2026-11', '2026-12'], '250'],
        ['one line lower when a year starts close to it', ['2026-11', '2026-12', '2027-01', '2027-02'], '264'],
        ['one line lower when it starts the year itself', ['2026-10', '2026-11', '2026-12', '2027-01'], '264'],
    ])('says the month is running %s', async (_, names, height) => {
        const months = names.map((month, index) => ({ ...MEASURED[0], month, status: index === 3 ? 'current' : 'complete' }));

        expect((await mountChart({ months })).get('[data-running]').attributes('y')).toBe(height);
    });

    it('ends that mention with the chart, so that it stays inside the card on a phone', async () => {
        const running = (await mountChart()).get('[data-running]');

        expect([running.attributes('x'), running.attributes('text-anchor')]).toEqual(['100%', 'end']);
    });

    it('describes itself by the last complete month, or by the running one without any', async () => {
        expect(labelOf(await mountChart())).toBe('Comptes qui reviennent, douze derniers mois. mars 2027, dernier mois complet : 0. Détail dans « Voir les valeurs ».');
        expect(labelOf(await mountChart({ months: LAUNCH }))).toBe('Comptes qui reviennent, douze derniers mois. avril 2027, en cours : 1. Détail dans « Voir les valeurs ».');
    });

    it('describes itself in english on an english page', async () => {
        expect(labelOf(await mountChart({ title: 'Returning accounts', milestones: [missing('2026-06')] }, { locale: 'en' })))
            .toBe('Returning accounts, last twelve months. March 2027, last full month: 0. Details under “Show values”. Markers: Missing ones in June 2026.');
    });

    describe('milestones', () => {
        it('marks nothing without one, nor for one outside the period', async () => {
            const wrapper = await mountChart({ milestones: [missing('2026-04'), lastVisit('2027-05')] });

            expect(wrapper.find('[data-milestone]').exists()).toBe(false);
            expect(wrapper.find('[data-milestone-legend]').exists()).toBe(false);
            expect(labelOf(wrapper)).not.toContain('Repères');
        });

        it('draws a solid line on the left edge of the month', async () => {
            const line = (await mountChart({ milestones: [missing('2026-08')] })).get('[data-milestone] line');

            expect(line.attributes('x1')).toBe('25%');
            expect(line.attributes('x2')).toBe('25%');
            expect(line.attributes('stroke-dasharray')).toBeUndefined();
        });

        it('writes the label towards the inside of the chart, and leaves it to the legend on a phone', async () => {
            const wrapper = await mountChart({ milestones: [lastVisit('2027-02'), missing('2026-06')] });
            const labels = wrapper.findAll('[data-milestone-label]');

            expect(labels.map((label) => [label.text(), label.attributes('text-anchor')])).toEqual([['Manquantes', 'start'], ['Dernière visite', 'end']]);
            expect(labels.every((label) => label.classes().includes('max-sm:hidden'))).toBe(true);
            expect(wrapper.get('[data-milestone-legend]').classes()).toContain('sm:hidden');
            expect(texts(wrapper, '[data-milestone-legend] li')).toEqual(['│ Manquantes, juin 2026', '│ Dernière visite, février 2027']);
        });

        it('leaves crowded labels to the legend on every width', async () => {
            const wrapper = await mountChart({ milestones: [missing('2027-01'), lastVisit('2027-03')] });

            expect(wrapper.findAll('[data-milestone] line')).toHaveLength(2);
            expect(wrapper.find('[data-milestone-label]').exists()).toBe(false);
            expect(wrapper.get('[data-milestone-legend]').classes()).not.toContain('sm:hidden');
        });

        it('lists them in the description, in the order of the months', async () => {
            expect(labelOf(await mountChart({ milestones: [lastVisit('2027-02'), missing('2026-06')] })))
                .toContain(' Repères : Manquantes en juin 2026, Dernière visite en février 2027.');
        });
    });

    it('shows no accessibility violation that axe can detect', async () => {
        const wrapper = await mountChart({ milestones: [missing('2026-06')] });

        await expectNoAxeViolations(wrapper.element);
    });
});
