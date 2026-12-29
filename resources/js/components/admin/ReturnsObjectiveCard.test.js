import { describe, it, expect } from 'vitest';
import { mountWithPlugins } from '../../tests/helpers';
import { expectNoAxeViolations } from '../../tests/axe';
import ReturnsObjectiveCard from './ReturnsObjectiveCard.vue';

const unmeasured = (month) => ({ month, status: 'unmeasured', value: null, reached: null, partialWindow: false });
const complete = (month, value, reached, partialWindow = false) => ({ month, status: 'complete', value, reached, partialWindow });
const current = (month, value, reached, partialWindow = false) => ({ month, status: 'current', value, reached, partialWindow });

const returning = (overrides = {}) => ({
    key: 'okr1',
    thresholds: { passable: 5, good: 12 },
    baseline: null,
    months: [unmeasured('2027-01'), complete('2027-02', 12, 'good'), complete('2027-03', 7, 'passable'), current('2027-04', 0, 'below')],
    lastComplete: { value: 7, delta: -5 },
    ...overrides,
});

const active = () => returning({
    key: 'okr2',
    thresholds: { passable: 50, good: 65 },
    baseline: { value: 42, on: '2026-12-26' },
    months: [unmeasured('2027-01'), complete('2027-02', 44, 'below', true), complete('2027-03', 51, 'passable')],
});

const logins = (...values) => returning({
    key: 'okr3',
    thresholds: { passable: 5, good: 15 },
    months: [unmeasured('2027-01'), ...values.map((value, index) => complete(`2027-0${index + 2}`, value, 'below'))],
});

const mountCard = (objective = returning(), milestones = []) => mountWithPlugins(ReturnsObjectiveCard, { props: { objective, measuredSince: '2027-02', milestones } });

const openValues = async (wrapper) => {
    await wrapper.get('button').trigger('click');

    return wrapper.findAll('tbody tr').map((row) => row.findAll('th, td').map((cell) => cell.text()));
};

describe('ReturnsObjectiveCard', () => {
    it('names the objective and what it counts', async () => {
        const wrapper = await mountCard();

        expect(wrapper.get('h2').text()).toBe('Comptes qui reviennent');
        expect(wrapper.text()).toContain('au moins deux jours de visite distincts');
    });

    it('gives the thresholds, and the baseline only where there is one', async () => {
        expect((await mountCard()).get('[data-role="thresholds"]').text()).toBe('Passable 5Bon 12');
        expect((await mountCard(active())).get('[data-role="thresholds"]').text()).toBe('Passable 50Bon 65Référence 42 (26/12/2026)');
    });

    it('lists the measured months, with their threshold in words and the running month named', async () => {
        const wrapper = await mountCard();

        expect(await openValues(wrapper)).toEqual([
            ['février 2027', '12', 'bon'],
            ['mars 2027', '7', 'passable'],
            ['avril 2027 (en cours)', '0', 'sous le seuil'],
        ]);
    });

    it('keeps the values folded until asked, and says so to assistive technologies', async () => {
        const wrapper = await mountCard();
        const button = wrapper.get('button');

        expect(button.text()).toBe('Voir les valeurs');
        expect(button.attributes('aria-expanded')).toBe('false');
        expect(wrapper.find('table').exists()).toBe(false);

        await button.trigger('click');

        expect(button.attributes('aria-expanded')).toBe('true');
        expect(wrapper.find(`#${button.attributes('aria-controls')} table`).exists()).toBe(true);

        await button.trigger('click');

        expect(wrapper.find('table').exists()).toBe(false);
    });

    it('marks as underestimated only the values whose window opened before the measure', async () => {
        const wrapper = await mountCard(active());
        const [february, march] = await openValues(wrapper);

        expect(february[1]).toBe('44 (sous-estimé)');
        expect(march[1]).toBe('51');
        expect(wrapper.get('[data-role="partial-window"]').text()).toBe('sous-estimé : la fenêtre de 90 jours commence avant le début de la mesure');
    });

    it('explains nothing under a table without an underestimated value', async () => {
        const wrapper = await mountCard();
        await openValues(wrapper);

        expect(wrapper.find('[data-role="partial-window"]').exists()).toBe(false);
    });

    it('says since when it measures while months are missing', async () => {
        expect((await mountCard()).text()).toContain('Mesure depuis février 2027');
        expect((await mountCard(returning({ months: [complete('2027-02', 1, 'below')] }))).text()).not.toContain('Mesure depuis');
    });

    it('says that no login came from the database while every measured month is at zero', async () => {
        const none = 'Aucune connexion depuis la base pour l’instant.';

        expect((await mountCard(logins(0, 0))).text()).toContain(none);
        expect((await mountCard(logins(0, 1))).text()).not.toContain(none);
    });

    it('keeps that sentence for the logins', async () => {
        const wrapper = await mountCard(returning({ months: [complete('2027-02', 0, 'below')] }));

        expect(wrapper.text()).not.toContain('Aucune connexion');
    });

    it('draws the objective above its values', async () => {
        const wrapper = await mountCard();

        expect(wrapper.get('svg[role="img"]').attributes('aria-label')).toContain('Comptes qui reviennent, douze derniers mois. mars 2027, dernier mois complet : 7.');
    });

    it('names under its month, on the whole width of the table, the feature that went live', async () => {
        const rows = await openValues(await mountCard(returning(), [
            { month: '2027-03', label: 'admin.returns.milestone.missing' },
            { month: '2027-04', label: 'admin.returns.milestone.last_visit' },
            { month: '2025-01', label: 'admin.returns.milestone.missing' },
        ]));

        expect(rows.map(([month]) => month)).toEqual(['février 2027', 'mars 2027', 'repère « Manquantes »', 'avril 2027 (en cours)', 'repère « Dernière visite »']);
        expect(rows[2]).toHaveLength(1);
    });

    it('shows no accessibility violation that axe can detect, values unfolded', async () => {
        const wrapper = await mountCard(active());
        await openValues(wrapper);

        await expectNoAxeViolations(wrapper.element);
    });
});
