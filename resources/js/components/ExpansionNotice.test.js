import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/vue3', async () => {
    const { reactive } = await import('vue');
    const page = reactive({ url: '/', props: {} });

    return { __page: page, usePage: () => page };
});

import { __page } from '@inertiajs/vue3';
import { expectNoAxeViolations } from '../tests/axe';
import { mountWithPlugins } from '../tests/helpers';
import ExpansionNotice from './ExpansionNotice.vue';

const COOKIE = 'wowplanet-expansion-notice';

const notice = (wrapper) => wrapper.find('[role="region"]');
const mountNotice = (locale = 'fr') => mountWithPlugins(ExpansionNotice, { locale });
const storedId = () => document.cookie.match(new RegExp(`(?:^|; )${COOKIE}=([^;]*)`))?.[1] ?? null;

function forget() {
    document.cookie = `${COOKIE}=; path=/; max-age=0`;
}

beforeEach(() => {
    forget();
    __page.props = { expansionNotice: { id: 7 } };
});

afterEach(() => {
    vi.restoreAllMocks();
    document.body.innerHTML = '';
    forget();
});

describe('ExpansionNotice', () => {
    it.each([
        ['fr', 'Annonce', 'Quêtes et hauts-faits sont maintenant rangés dans l’extension où ils sont sortis. Vos totaux par extension changent, pas votre progression.', 'Voir ce qui change', '/faq', 'Fermer l’annonce'],
        ['en', 'Announcement', 'Quests and achievements are now sorted by the expansion they were released in. Your totals per expansion change, your progress does not.', 'See what changed', '/en/faq', 'Dismiss the announcement'],
    ])('announces in %s that the totals changed, and leads to the question of the faq', async (locale, label, text, action, faq, dismiss) => {
        const wrapper = await mountNotice(locale);

        expect(notice(wrapper).attributes('aria-label')).toBe(label);
        expect(wrapper.get('p').text()).toBe(`${text} ${action}`);
        expect(wrapper.get('a').attributes('href')).toBe(`${faq}#comment-sont-datees-les-extensions`);
        expect(wrapper.get('button').attributes('aria-label')).toBe(dismiss);
    });

    it.each([[null], [undefined]])('shows nothing when the server announces %s', async (expansionNotice) => {
        __page.props = { expansionNotice };

        expect(notice(await mountNotice()).exists()).toBe(false);
    });

    it('goes away at once when dismissed, remembers which one, and gives the focus to the main content', async () => {
        document.body.innerHTML = '<main id="main-content" tabindex="-1"></main>';
        const wrapper = await mountNotice();

        await wrapper.get('button').trigger('click');

        expect(notice(wrapper).exists()).toBe(false);
        expect(storedId()).toBe('7');
        expect(document.activeElement.id).toBe('main-content');
    });

    it('keeps the cookie longer than the 14 days of the notice', async () => {
        const written = vi.spyOn(document, 'cookie', 'set');
        const wrapper = await mountNotice();

        await wrapper.get('button').trigger('click');

        const maxAge = Number(written.mock.calls.at(-1)[0].match(/max-age=(\d+)/)[1]);
        expect(maxAge).toBeGreaterThanOrEqual(14 * 24 * 60 * 60);
    });

    it('stays away on a page kept in the history, whose props still carry it', async () => {
        document.cookie = `${COOKIE}=7; path=/`;

        expect(notice(await mountNotice()).exists()).toBe(false);
    });

    it('comes back for another reclassification', async () => {
        const wrapper = await mountNotice();
        await wrapper.get('button').trigger('click');

        __page.props = { expansionNotice: { id: 8 } };
        await wrapper.vm.$nextTick();

        expect(notice(wrapper).exists()).toBe(true);
    });

    it('is not dismissed by following its link', async () => {
        const wrapper = await mountNotice();

        await wrapper.get('a').trigger('click');

        expect(notice(wrapper).exists()).toBe(true);
        expect(storedId()).toBeNull();
    });

    it('shows no accessibility violation that axe can detect', async () => {
        await expectNoAxeViolations((await mountNotice()).element);
    });
});
