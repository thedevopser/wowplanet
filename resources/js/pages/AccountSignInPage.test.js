import { describe, it, expect, vi } from 'vitest';

vi.mock('@inertiajs/vue3', () => ({
    Head: { name: 'Head', render: () => null },
    Link: { name: 'Link', props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ url: '/mon-compte/score', component: 'AccountSignInPage', props: {} }),
    router: { visit: vi.fn(), on: vi.fn() },
}));

import { mountWithPlugins } from '../tests/helpers';
import AppLayout from '../layouts/AppLayout.vue';
import AccountSignInPage from './AccountSignInPage.vue';
import { expectNoAxeViolations } from '../tests/axe';

describe('AccountSignInPage', () => {
    it('says the account needs a Battle.net sign-in, under a single first-level heading', async () => {
        const wrapper = await mountWithPlugins(AccountSignInPage);

        expect(wrapper.findAll('h1').map((heading) => heading.text())).toEqual(['Connectez-vous pour accéder à votre compte']);
        expect(wrapper.text()).toContain('Battle.net');
    });

    it('signs in through Battle.net with a full page load, from the account and back to the page asked for', async () => {
        const wrapper = await mountWithPlugins(AccountSignInPage);

        expect(wrapper.get('[data-sign-in] a').attributes('href')).toBe('/auth/blizzard/redirect?from=account&remember=1&return=%2Fmon-compte%2Fscore');
    });

    it('offers to be remembered, the box checked', async () => {
        const wrapper = await mountWithPlugins(AccountSignInPage);

        expect(wrapper.get('[data-sign-in] input[type="checkbox"]').element.checked).toBe(true);
    });

    it('is rendered inside the application layout', () => {
        expect(AccountSignInPage.layout).toBe(AppLayout);
    });

    it('shows no accessibility violation that axe can detect', async () => {
        const wrapper = await mountWithPlugins(AccountSignInPage);

        await expectNoAxeViolations(wrapper.element);
    });
});

describe('AccountSignInPage in english', () => {
    it('asks to sign in in english and comes back to the english site', async () => {
        const wrapper = await mountWithPlugins(AccountSignInPage, { locale: 'en' });

        expect(wrapper.get('h1').text()).toBe('Log in to access your account');
        expect(wrapper.get('[data-sign-in] a').attributes('href')).toBe('/auth/blizzard/redirect?lang=en&from=account&remember=1&return=%2Fmon-compte%2Fscore');
    });
});
