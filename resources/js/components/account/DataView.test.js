import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { flushPromises } from '@vue/test-utils';
import axios from 'axios';

vi.mock('axios');
vi.mock('@inertiajs/vue3', async () => {
    const { reactive } = await import('vue');
    const page = reactive({ url: '/mon-compte/donnees', component: 'AccountPage', props: {} });

    return {
        __page: page,
        Link: { name: 'Link', props: ['href'], template: '<a :href="href"><slot /></a>' },
        usePage: () => page,
    };
});

import { __page } from '@inertiajs/vue3';
import { mountWithPlugins } from '../../tests/helpers';
import { expectNoAxeViolations } from '../../tests/axe';
import DataView from './DataView.vue';

const FAILED = 'La suppression n’a pas abouti. Rien n’a été effacé.';

let wrapper;
const assign = vi.fn();

async function mountView({ battletag = 'Lea#2187', locale = 'fr' } = {}) {
    __page.props = { auth: { battletag } };
    wrapper = await mountWithPlugins(DataView, { locale, attachTo: document.body });

    return wrapper;
}

async function openDialog(options) {
    await mountView(options);
    await wrapper.get('[data-delete]').trigger('click');
    await flushPromises();
}

const dialog = () => document.querySelector('[role="dialog"]');
const field = () => dialog().querySelector('input');
const confirm = () => dialog().querySelector('[data-confirm]');
const cancel = () => dialog().querySelector('[data-cancel]');

async function type(value) {
    field().value = value;
    field().dispatchEvent(new Event('input'));
    await flushPromises();
}

async function submit() {
    dialog().querySelector('form').dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
    await flushPromises();
}

beforeEach(() => {
    vi.stubGlobal('location', { ...window.location, assign });
    __page.url = '/mon-compte/donnees';
});

afterEach(() => {
    wrapper?.unmount();
    document.body.innerHTML = '';
    vi.unstubAllGlobals();
    vi.resetAllMocks();
});

describe('DataView', () => {
    it('lists what is kept and leads to the privacy page', async () => {
        await mountView();

        expect(wrapper.get('h2').text()).toBe('Données et confidentialité');
        expect(wrapper.findAll('[data-kept] li')).toHaveLength(8);
        expect(wrapper.get('[data-kept]').text()).toContain('BattleTag');
        expect(wrapper.text()).toContain('Les journaux techniques suivent leur propre durée');
        expect(wrapper.find('a[href="/privacy"]').exists()).toBe(true);
    });

    it('asks for the battle tag, the focus on the field', async () => {
        await openDialog();

        expect(dialog().textContent).toContain('Supprimer définitivement vos données ?');
        expect(dialog().querySelector('label').textContent).toContain('Pour confirmer, saisissez votre BattleTag : Lea#2187');
        expect(document.activeElement).toBe(field());
        expect(confirm().disabled).toBe(true);
    });

    it.each([
        ['Lea#2187', false],
        ['  lea#2187 ', false],
        ['Lea#218', true],
        ['SUPPRIMER', true],
        ['', true],
    ])('typed « %s », the deletion is refused: %s', async (typed, disabled) => {
        await openDialog();
        await type(typed);

        expect(confirm().disabled).toBe(disabled);
    });

    it.each([
        ['fr', 'Pour confirmer, saisissez SUPPRIMER', 'supprimer'],
        ['en', 'To confirm, type DELETE', 'delete'],
    ])('without a known battle tag, asks in %s for a word', async (locale, label, word) => {
        await openDialog({ battletag: '', locale });

        expect(dialog().querySelector('label').textContent).toContain(label);
        await type('  ');
        expect(confirm().disabled).toBe(true);
        await type(word);
        expect(confirm().disabled).toBe(false);
    });

    it('does nothing on Enter while the text does not match', async () => {
        await openDialog();
        await type('Lea');
        await submit();

        expect(axios.post).not.toHaveBeenCalled();
    });

    it('deletes, then loads the whole home page', async () => {
        axios.post.mockResolvedValue({ status: 204 });
        await openDialog();
        await type('lea#2187');
        await submit();

        expect(axios.post).toHaveBeenCalledExactlyOnceWith('/api/account/data/delete', { confirmation: 'lea#2187' });
        expect(assign).toHaveBeenCalledExactlyOnceWith('/');
    });

    it('comes back to the english home page', async () => {
        axios.post.mockResolvedValue({ status: 204 });
        __page.url = '/en/my-account/donnees';
        await openDialog({ locale: 'en' });
        await type('Lea#2187');
        await submit();

        expect(assign).toHaveBeenCalledExactlyOnceWith('/en');
    });

    it('locks the dialog while the deletion runs, and sends it once', async () => {
        axios.post.mockReturnValue(new Promise(() => {}));
        await openDialog();
        await type('Lea#2187');
        await submit();
        await submit();

        expect(axios.post).toHaveBeenCalledOnce();
        expect(dialog().getAttribute('aria-busy')).toBe('true');
        expect([field().disabled, cancel().disabled, confirm().disabled]).toEqual([true, true, true]);
    });

    it('says that nothing was erased when it fails, and tries again', async () => {
        axios.post.mockRejectedValueOnce(new Error('500')).mockResolvedValueOnce({ status: 204 });
        await openDialog();
        await type('Lea#2187');
        await submit();

        const alert = dialog().querySelector('[role="alert"]');
        expect(alert.textContent).toContain(FAILED);
        expect(document.activeElement.contains(alert)).toBe(true);
        expect(assign).not.toHaveBeenCalled();

        [...alert.querySelectorAll('button')].find((button) => button.textContent.includes('Réessayer')).click();
        await flushPromises();

        expect(axios.post).toHaveBeenCalledTimes(2);
        expect(assign).toHaveBeenCalledExactlyOnceWith('/');
    });

    it('cancels without deleting, and opens again empty', async () => {
        axios.post.mockRejectedValue(new Error('500'));
        await openDialog();
        await type('Lea#2187');
        await submit();
        cancel().click();
        await flushPromises();

        expect(dialog()).toBeNull();

        await wrapper.get('[data-delete]').trigger('click');
        await flushPromises();

        expect(field().value).toBe('');
        expect(dialog().querySelector('[role="alert"]')).toBeNull();
    });

    it('shows no accessibility violation that axe can detect, dialog included', async () => {
        await openDialog();

        await expectNoAxeViolations(wrapper.element);
        await expectNoAxeViolations(dialog());
    });
});
