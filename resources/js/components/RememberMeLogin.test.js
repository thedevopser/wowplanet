import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => {
    const { reactive } = await import('vue');
    const page = reactive({ url: '/mon-compte/score', component: 'AccountSignInPage', props: {} });

    return {
        __page: page,
        Link: { name: 'Link', props: ['href'], template: '<a :href="href"><slot /></a>' },
        usePage: () => page,
    };
});

import { __page } from '@inertiajs/vue3';
import { mountWithPlugins } from '../tests/helpers';
import RememberMeLogin from './RememberMeLogin.vue';

const link = (wrapper) => wrapper.get('a').attributes('href');

beforeEach(() => Object.assign(__page, { url: '/mon-compte/score', component: 'AccountSignInPage' }));

describe('RememberMeLogin', () => {
    it('offers to log in and to be remembered, the box checked', async () => {
        const wrapper = await mountWithPlugins(RememberMeLogin);

        expect(wrapper.get('a').text()).toBe('Se connecter avec Battle.net');
        expect(wrapper.get('label').text()).toBe('Se souvenir de moi');
        expect(wrapper.text()).toContain('Vous restez connecté 30 jours sur cet appareil.');
        expect(wrapper.get('input').element.checked).toBe(true);
        expect(link(wrapper)).toBe('/auth/blizzard/redirect?from=account&remember=1&return=%2Fmon-compte%2Fscore');
    });

    it('asks for nothing once unchecked', async () => {
        const wrapper = await mountWithPlugins(RememberMeLogin);

        await wrapper.get('input').setValue(false);

        expect(link(wrapper)).toBe('/auth/blizzard/redirect?from=account&return=%2Fmon-compte%2Fscore');
    });

    it('comes back checked at the next invitation', async () => {
        const wrapper = await mountWithPlugins(RememberMeLogin);
        await wrapper.get('input').setValue(false);
        wrapper.unmount();

        expect((await mountWithPlugins(RememberMeLogin)).get('input').element.checked).toBe(true);
    });

    it('leaves with a full page load', async () => {
        const wrapper = await mountWithPlugins(RememberMeLogin);

        expect(wrapper.findComponent({ name: 'Link' }).exists()).toBe(false);
    });

    it('speaks english and comes back to the english site', async () => {
        __page.url = '/en/my-account';
        const wrapper = await mountWithPlugins(RememberMeLogin, { locale: 'en' });

        expect(wrapper.get('a').text()).toBe('Log in with Battle.net');
        expect(wrapper.get('label').text()).toBe('Remember me');
        expect(wrapper.text()).toContain('You stay logged in for 30 days on this device.');
        expect(link(wrapper)).toBe('/auth/blizzard/redirect?lang=en&from=account&remember=1&return=%2Fen%2Fmy-account');
    });
});
