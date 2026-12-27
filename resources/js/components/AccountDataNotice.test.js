import { describe, it, expect, vi } from 'vitest';

vi.mock('@inertiajs/vue3', () => ({
    Link: { name: 'Link', props: ['href'], template: '<a data-inertia-link :href="href"><slot /></a>' },
    usePage: () => ({ props: {} }),
}));

import { expectNoAxeViolations } from '../tests/axe';
import { LEGACY_PALETTE, mountWithPlugins } from '../tests/helpers';
import AccountDataNotice from './AccountDataNotice.vue';

const REFRESH_URL = '/auth/blizzard/redirect?from=account&trigger=refresh&return=%2Fmon-compte%2Fscore';

const mountNotice = (props = {}, locale = 'fr') => mountWithPlugins(AccountDataNotice, {
    locale,
    props: { accountDataAt: '2026-12-16T20:00:00+00:00', refreshUrl: REFRESH_URL, ...props },
});

describe('AccountDataNotice', () => {
    it('says from when the data of the account is', async () => {
        const notice = (await mountNotice()).get('[role="region"]');

        expect(notice.attributes('aria-label')).toBe('Données du compte');
        expect(notice.get('p').text()).toBe('Les données de votre compte datent du 16 décembre.');
    });

    it('writes the date in the language of the page', async () => {
        const wrapper = await mountNotice({}, 'en');

        expect(wrapper.get('p').text()).toBe('Your account data is from December 16.');
        expect(wrapper.get('a').text()).toBe('Refresh');
        expect(wrapper.get('button').attributes('aria-label')).toBe('Hide until next visit');
    });

    it('dates the data in Paris, whatever the zone of the reader', async () => {
        const wrapper = await mountNotice({ accountDataAt: '2026-12-16T23:30:00+00:00' });

        expect(wrapper.get('p').text()).toContain('17 décembre');
    });

    it('says the data is out of date when nothing dates it', async () => {
        const wrapper = await mountNotice({ accountDataAt: null });

        expect(wrapper.get('p').text()).toBe('Les données de votre compte ne sont plus à jour.');
    });

    it('refreshes through a full page load towards Battle.net', async () => {
        const link = (await mountNotice()).get('a');

        expect(link.text()).toBe('Actualiser');
        expect(link.attributes('href')).toBe(REFRESH_URL);
        expect(link.attributes('data-inertia-link')).toBeUndefined();
    });

    it('asks to be hidden from its named button', async () => {
        const wrapper = await mountNotice();
        const button = wrapper.get('button');

        await button.trigger('click');

        expect(button.attributes('aria-label')).toBe('Masquer jusqu’à la prochaine visite');
        expect(wrapper.emitted('dismiss')).toHaveLength(1);
    });

    it('informs without interrupting, and only uses the tokens of the theme', async () => {
        const wrapper = await mountNotice();

        expect(wrapper.find('[role="alert"]').exists()).toBe(false);
        expect(wrapper.html()).not.toMatch(LEGACY_PALETTE);
        await expectNoAxeViolations(wrapper.element);
    });
});
