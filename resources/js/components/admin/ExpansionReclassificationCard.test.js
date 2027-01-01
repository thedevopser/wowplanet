import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises } from '@vue/test-utils';

const reload = vi.fn();

vi.mock('@inertiajs/vue3', () => ({
    Link: { name: 'Link', props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { reload: (...args) => reload(...args) },
    usePage: () => ({ props: {} }),
}));

import axios from 'axios';
vi.mock('axios');

import { mountWithPlugins } from '../../tests/helpers';
import { expectNoAxeViolations } from '../../tests/axe';
import { useToastStore } from '../../stores/toasts';
import ExpansionReclassificationCard from './ExpansionReclassificationCard.vue';

const REPORT = { id: 8, createdAt: '2027-01-01T09:41:00' };
const TYPES = [
    { type: 'quest', active: 22148, unchanged: 17749, changed: 4399 },
    { type: 'achievement', active: 8706, unchanged: 3242, changed: 5464 },
    { type: 'appearance', active: 49464, unchanged: 0, changed: 49464 },
    { type: 'recipe', active: 11042, unchanged: 11042, changed: 0 },
];
const LATEST = { id: 3, createdAt: '2027-01-02T10:12:00', elements: 41896, undoneAt: null };

const state = (overrides = {}) => ({ refusal: null, importRunning: false, latest: null, canUndo: false, reportStale: false, ...overrides });
const UNDONE = { ...LATEST, undoneAt: '2027-01-02T10:20:00' };
const undone = (overrides = {}) => state({ latest: UNDONE, ...overrides });
const applied = (overrides = {}) => state({ latest: LATEST, canUndo: true, ...overrides });

let wrapper;

async function mountCard(reclassification = state(), props = {}) {
    wrapper = await mountWithPlugins(ExpansionReclassificationCard, {
        props: { reclassification, report: REPORT, types: TYPES, ...props },
        attachTo: document.body,
    });

    return wrapper;
}

const spaced = (text) => text.replace(/\s+/g, ' ').trim();
const applyButton = () => wrapper.get('[data-action="reclassify"]');
const undoButton = () => wrapper.find('[data-action="undo"]');
const dialog = () => document.querySelector('[role="dialog"]');
const dialogButton = (label) => [...dialog().querySelectorAll('button')].find((button) => button.textContent.trim() === label);
const pieces = (element) => [...element.children].map((child) => spaced(child.textContent)).join(' ');
const alerts = () => wrapper.findAll('[role="alert"]').map((alert) => pieces(alert.element));

// Inertia answers a reload by its callbacks: a page read again, or a request that fails.
const readAgain = (props = {}) => reload.mockImplementation(async ({ onSuccess, onFinish }) => {
    await wrapper.setProps(props);
    onSuccess();
    onFinish();
});
const failToRead = () => reload.mockImplementation(({ onFinish }) => onFinish());

async function openDialog() {
    await applyButton().trigger('click');
    await flushPromises();
}

async function confirm() {
    await openDialog();
    dialogButton('Appliquer').click();
    await flushPromises();
    await new Promise((resolve) => setTimeout(resolve));
}

async function confirmUndo() {
    await undoButton().trigger('click');
    await flushPromises();
    dialogButton('Annuler le reclassement').click();
    await flushPromises();
    await new Promise((resolve) => setTimeout(resolve));
}

beforeEach(() => {
    vi.clearAllMocks();
    readAgain();
});

afterEach(() => wrapper.unmount());

describe('ExpansionReclassificationCard', () => {
    it('offers the action first, and says that nothing was applied yet', async () => {
        await mountCard();

        expect(wrapper.get('h2').text()).toBe('Reclassement');
        expect(applyButton().text()).toBe('Appliquer le reclassement');
        expect(applyButton().classes()).toContain('bg-accent');
        expect(applyButton().attributes('disabled')).toBeUndefined();
        expect(wrapper.text()).toContain('Aucun reclassement appliqué : rien à annuler.');
        expect(undoButton().exists()).toBe(false);
        expect(alerts()).toEqual([]);
    });

    it('asks first, with what would change by type, and the button that gives up in focus', async () => {
        await mountCard();
        await openDialog();

        expect(dialog().textContent).toContain('Appliquer le reclassement\u00a0?');
        expect(spaced(dialog().textContent)).toContain('D’après le rapport du 01/01/2027 à 09:41 :');
        expect([...dialog().querySelectorAll('tr')].map((row) => [...row.children].map((cell) => spaced(cell.textContent)))).toEqual([
            ['Type', 'Actifs', 'Changent d’extension'],
            ['Quêtes', '22 148', '4 399'],
            ['Hauts faits', '8 706', '5 464'],
            ['Recettes', '11 042', '0'],
        ]);
        expect(document.activeElement).toBe(dialogButton('Ne pas appliquer'));
        expect(axios.post).not.toHaveBeenCalled();
    });

    it('sends nothing when the maintainer gives up', async () => {
        await mountCard();
        await openDialog();

        dialogButton('Ne pas appliquer').click();
        await flushPromises();

        expect(dialog()).toBeNull();
        expect(axios.post).not.toHaveBeenCalled();
        expect(reload).not.toHaveBeenCalled();
    });

    it('says which type the report does not hold', async () => {
        await mountCard(state(), { types: TYPES.slice(0, 1) });
        await openDialog();

        expect([...dialog().querySelectorAll('tbody tr')].map(pieces)).toEqual([
            'Quêtes 22 148 4 399', 'Hauts faits Absent de ce rapport', 'Recettes Absent de ce rapport',
        ]);
    });

    it('waits for the answer with the dialog open, both buttons out of reach', async () => {
        let answer;
        axios.post.mockReturnValue(new Promise((resolve) => (answer = resolve)));
        await mountCard();
        await confirm();

        expect(axios.post).toHaveBeenCalledExactlyOnceWith('/api/admin/expansion-reclassifications');
        expect(dialogButton('Appliquer').getAttribute('aria-busy')).toBe('true');
        expect(dialogButton('Ne pas appliquer').disabled).toBe(true);

        answer({ data: { id: 3, elements: 1 } });
        await flushPromises();
        expect(dialog()).toBeNull();
    });

    it('reads the page again once applied, tells how many elements, and gives the focus to the card', async () => {
        axios.post.mockResolvedValue({ data: { id: 3, elements: 41896 } });
        await mountCard();
        readAgain({ reclassification: applied() });
        await confirm();

        expect(dialog()).toBeNull();
        expect(spaced(useToastStore().show.mock.calls[0][0].description)).toBe('41 896 éléments mis à jour');
        expect(useToastStore().show.mock.calls[0][0]).toMatchObject({ title: 'Reclassement appliqué', tone: 'success' });
        expect(document.activeElement).toBe(wrapper.get('h2').element);
        expect(spaced(wrapper.text())).toContain('Appliqué le 02/01/2027 à 10:12 · 41 896 éléments mis à jour');
        expect(applyButton().classes()).not.toContain('bg-accent');
    });

    it('says when there was nothing to change, and keeps the last reclassification', async () => {
        axios.post.mockResolvedValue({ data: { id: null, elements: 0 } });
        await mountCard(applied());
        await confirm();

        expect(useToastStore().show).toHaveBeenCalledExactlyOnceWith({
            title: 'Rien à changer',
            description: 'Chaque élément a déjà l’extension et l’origine attendues.',
            tone: 'info',
        });
        expect(spaced(wrapper.text())).toContain('Appliqué le 02/01/2027 à 10:12');
    });

    it('warns that the report is older than the reclassification, in the card and instead of its figures', async () => {
        await mountCard(applied({ reportStale: true }));

        expect(wrapper.text()).toContain('Le rapport affiché date d’avant ce reclassement.');
        await openDialog();
        expect(dialog().textContent).toContain('Le rapport date d’avant le dernier reclassement : ses écarts ne valent plus.');
        expect(dialog().querySelector('table')).toBeNull();
    });

    it('warns that the reclassification in force could no longer be undone', async () => {
        await mountCard(applied());
        await openDialog();

        expect(spaced(dialog().textContent)).toContain('Si des éléments changent, le reclassement du 02/01/2027 à 10:12 ne pourra plus être annulé, et le bandeau repart pour 14 jours.');
        expect(dialog().textContent).not.toContain('Un bandeau annoncera');
        expect(dialog().querySelector('table')).not.toBeNull();
    });

    it.each([['nothing was applied', state()], ['the last one is undone', undone()]])('only announces the notice when %s', async (_, reclassification) => {
        await mountCard(reclassification);
        await openDialog();

        expect(dialog().textContent).toContain('Un bandeau annoncera le changement pendant 14 jours sur les pages publiques.');
        expect(dialog().textContent).not.toContain('ne pourra plus être annulé');
    });

    it('warns that the report was made between the reclassification and its undo', async () => {
        await mountCard(undone({ reportStale: true }));

        expect(wrapper.text()).toContain('Le rapport affiché date d’avant l’annulation.');
        expect(wrapper.text()).toContain('Produisez-en un nouveau pour relire les écarts.');
        await openDialog();
        expect(dialog().textContent).toContain('Le rapport date d’avant l’annulation : ses écarts ne valent plus.');
        expect(dialog().querySelector('table')).toBeNull();
    });

    it.each([['in force', applied()], ['undone', undone()]])('trusts the report the server trusts, the reclassification %s', async (_, reclassification) => {
        await mountCard(reclassification);

        expect(wrapper.text()).not.toContain('Le rapport affiché date d’avant');
        await openDialog();
        expect(dialog().querySelector('table')).not.toBeNull();
    });

    it('leads with the action again once the last reclassification is undone', async () => {
        await mountCard(undone());

        expect(applyButton().classes()).toContain('bg-accent');
    });

    it.each([
        ['report_missing', null, 'Produisez d’abord un rapport. Le reclassement applique ce que le dernier rapport propose.', 'border-warning'],
        ['report_outdated', null, 'Le dernier rapport ne correspond plus aux preuves présentes. Produisez un nouveau rapport et relisez ses écarts avant de reclasser.', 'border-warning'],
        ['import_running', null, 'Un import est en cours. Le reclassement et l’annulation se lancent une fois l’import terminé.', 'border-warning'],
        ['evidence_unreadable', 'database/data/expansion-evidence/att/quest.csv', 'Reclassement impossible : fichier de preuves absent ou illisible. database/data/expansion-evidence/att/quest.csv', 'border-danger'],
    ])('disables the action and says why on %s', async (reason, file, message, border) => {
        await mountCard(state({ refusal: { reason, file }, importRunning: reason === 'import_running' }));

        expect(applyButton().attributes('disabled')).toBeDefined();
        expect(alerts()).toEqual([message]);
        expect(wrapper.get('[role="alert"]').classes()).toContain(border);
        expect(applyButton().attributes('aria-describedby')).toBe(wrapper.get('[role="alert"]').attributes('id'));
    });

    it('explains a refusal that comes after the click, and leaves the action open', async () => {
        axios.post.mockRejectedValue({ response: { status: 409, data: { reason: 'busy', message: 'The catalogue…' } } });
        await mountCard();
        await confirm();

        expect(dialog()).toBeNull();
        expect(reload).toHaveBeenCalledOnce();
        expect(alerts()).toEqual(['Le catalogue est occupé par une autre écriture. Rien n’a changé. Réessayez dans un instant.']);
        expect(document.activeElement).toBe(wrapper.get('[role="alert"]').element);
        expect(applyButton().attributes('disabled')).toBeUndefined();
        expect(useToastStore().show).not.toHaveBeenCalled();
    });

    it('says a refusal once when the page read again announces the same one', async () => {
        axios.post.mockRejectedValue({ response: { status: 409, data: { reason: 'import_running' } } });
        await mountCard();
        readAgain({ reclassification: state({ refusal: { reason: 'import_running', file: null }, importRunning: true }) });
        await confirm();

        expect(alerts()).toEqual(['Un import est en cours. Le reclassement et l’annulation se lancent une fois l’import terminé.']);
        expect(document.activeElement).toBe(wrapper.get('[role="alert"]').element);
    });

    it.each([
        ['a server error', { response: { status: 500, data: { message: 'SQLSTATE' } } }],
        ['a cut network', new Error('Network Error')],
    ])('does not pretend to know the result after %s', async (_, failure) => {
        axios.post.mockRejectedValue(failure);
        await mountCard();
        await confirm();

        expect(alerts()).toEqual(['Le serveur n’a pas confirmé le résultat. L’état affiché vient d’être relu : vérifiez la date du dernier reclassement avant de recommencer.']);
    });

    it('asks to load the page again when it could not be read either', async () => {
        axios.post.mockRejectedValue(new Error('Network Error'));
        await mountCard();
        failToRead();
        await confirm();

        expect(alerts()).toEqual(['Le serveur n’a pas confirmé le résultat. Rechargez la page avant de recommencer.']);
    });

    it('does not leave a stale state unsaid after a success', async () => {
        axios.post.mockResolvedValue({ data: { id: 3, elements: 2 } });
        await mountCard();
        failToRead();
        await confirm();

        expect(useToastStore().show).toHaveBeenCalledOnce();
        expect(alerts()).toEqual(['L’état affiché n’a pas pu être relu. Rechargez la page.']);
    });

    it('does not ask the server again when it already had too many requests', async () => {
        axios.post.mockRejectedValue({ response: { status: 429, data: {} } });
        await mountCard();
        await confirm();

        expect(alerts()).toEqual(['Trop de demandes. Réessayez dans un instant.']);
        expect(reload).not.toHaveBeenCalled();
    });

    it('drops the message at the next attempt, and once a new report is made', async () => {
        axios.post.mockRejectedValue({ response: { status: 422, data: { reason: 'report_outdated' } } });
        await mountCard();
        await confirm();
        expect(alerts()).toHaveLength(1);

        await openDialog();
        expect(alerts()).toHaveLength(0);
        dialogButton('Ne pas appliquer').click();
        await flushPromises();

        await confirm();
        expect(alerts()).toHaveLength(1);
        await wrapper.setProps({ report: { ...REPORT, id: 9 } });
        expect(alerts()).toHaveLength(0);
    });

    it.each([
        ['at rest', state()],
        ['refused', state({ refusal: { reason: 'evidence_unreadable', file: 'att/quest.csv' } })],
        ['applied', applied()],
        ['applied, during an import', applied({ refusal: { reason: 'import_running', file: null }, importRunning: true })],
        ['undone', undone()],
    ])('shows no accessibility violation that axe can detect %s', async (_, reclassification) => {
        await mountCard(reclassification);
        await expectNoAxeViolations(wrapper.element);
    });

    it('shows none in the dialog either', async () => {
        await mountCard();
        await openDialog();
        await expectNoAxeViolations(dialog());
    });

    describe('undoing', () => {
        it('tells when the last reclassification was undone, and offers nothing more to undo', async () => {
            await mountCard(undone());

            const text = spaced(wrapper.text());
            expect(text).toContain('Appliqué le 02/01/2027 à 10:12 · 41 896 éléments mis à jour');
            expect(text).toContain('Annulé le 02/01/2027 à 10:20. Rien à annuler.');
            expect(undoButton().exists()).toBe(false);
        });

        it('asks first, says what comes back, and puts the button that gives up in focus', async () => {
            await mountCard(applied());
            expect(undoButton().text()).toBe('Annuler ce reclassement');
            await undoButton().trigger('click');
            await flushPromises();

            expect(spaced(dialog().textContent)).toContain('Annuler le reclassement du 02/01/2027 ?');
            expect(spaced(dialog().textContent)).toContain('Chaque élément reclassé retrouve l’extension et l’origine qu’il avait avant. Les éléments arrivés depuis ne changent pas. Le bandeau est retiré du site.');
            expect(document.activeElement).toBe(dialogButton('Garder le reclassement'));

            dialogButton('Garder le reclassement').click();
            await flushPromises();
            expect(dialog()).toBeNull();
            expect(axios.post).not.toHaveBeenCalled();
        });

        it('waits for the answer with the dialog open, both buttons out of reach', async () => {
            let answer;
            axios.post.mockReturnValue(new Promise((resolve) => (answer = resolve)));
            await mountCard(applied());
            await confirmUndo();

            expect(axios.post).toHaveBeenCalledExactlyOnceWith('/api/admin/expansion-reclassifications/3/undo');
            expect(dialogButton('Annuler le reclassement').getAttribute('aria-busy')).toBe('true');
            expect(dialogButton('Garder le reclassement').disabled).toBe(true);

            answer({ data: { id: 3, elements: 1 } });
            await flushPromises();
            expect(dialog()).toBeNull();
        });

        it.each([[41896, '41 896 éléments rendus à leur état d’avant'], [1, '1 élément rendu à son état d’avant']])('reads the page again once undone, and tells how many of %d', async (elements, description) => {
            axios.post.mockResolvedValue({ data: { id: 3, elements } });
            await mountCard(applied());
            readAgain({ reclassification: undone() });
            await confirmUndo();

            expect(spaced(useToastStore().show.mock.calls[0][0].description)).toBe(description);
            expect(useToastStore().show.mock.calls[0][0]).toMatchObject({ title: 'Reclassement annulé', tone: 'success' });
            expect(document.activeElement).toBe(wrapper.get('h2').element);
            expect(wrapper.text()).toContain('Rien à annuler.');
            expect(undoButton().exists()).toBe(false);
        });

        it('stays shown during an import, disabled, with the reason', async () => {
            await mountCard(applied({ refusal: { reason: 'import_running', file: null }, importRunning: true }));

            expect(undoButton().attributes('disabled')).toBeDefined();
            expect(undoButton().attributes('aria-describedby')).toBe(wrapper.get('[role="alert"]').attributes('id'));
        });

        it.each(['report_missing', 'report_outdated', 'evidence_unreadable'])('stays open on %s, which only stops a reclassification', async (reason) => {
            await mountCard(applied({ refusal: { reason, file: null } }));

            expect(applyButton().attributes('disabled')).toBeDefined();
            expect(undoButton().attributes('disabled')).toBeUndefined();
            expect(undoButton().attributes('aria-describedby')).toBeUndefined();
        });

        it.each([
            ['the state was read again', () => readAgain({ reclassification: undone() }), 'L’état affiché vient d’être relu.'],
            ['the state could not be read', failToRead, 'Rechargez la page.'],
        ])('says that it can no longer be undone, and whether %s', async (_, answerToReload, state) => {
            axios.post.mockRejectedValue({ response: { status: 409, data: { reason: 'not_undoable' } } });
            await mountCard(applied());
            answerToReload();
            await confirmUndo();

            expect(alerts()).toEqual([`Ce reclassement ne s’annule plus. Il a déjà été annulé, ou un autre l’a remplacé. ${state}`]);
            expect(document.activeElement).toBe(wrapper.get('[role="alert"]').element);
            expect(useToastStore().show).not.toHaveBeenCalled();
        });

        it('does not pretend to know the result after a cut network', async () => {
            axios.post.mockRejectedValue(new Error('Network Error'));
            await mountCard(applied());
            await confirmUndo();

            expect(alerts()[0]).toContain('Le serveur n’a pas confirmé le résultat.');
            expect(undoButton().attributes('disabled')).toBeUndefined();
        });

        it('shows no accessibility violation that axe can detect in its dialog', async () => {
            await mountCard(applied());
            await undoButton().trigger('click');
            await flushPromises();
            await expectNoAxeViolations(dialog());
        });
    });
});
