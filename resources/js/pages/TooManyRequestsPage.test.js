import { describe, it, expect, vi } from 'vitest';

vi.mock('@inertiajs/vue3', () => ({
    Head: { name: 'Head', render: () => null },
    Link: { name: 'Link', props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ url: '/character/hyjal/thrall', props: {} }),
    router: { visit: vi.fn(), on: vi.fn() },
}));

import { mountWithPlugins, LEGACY_PALETTE } from '../tests/helpers';
import AppLayout from '../layouts/AppLayout.vue';
import TooManyRequestsPage from './TooManyRequestsPage.vue';
import { expectNoAxeViolations } from '../tests/axe';

describe('TooManyRequestsPage', () => {
    it('asks the visitor to wait a minute, under a single heading', async () => {
        const wrapper = await mountWithPlugins(TooManyRequestsPage);

        expect(wrapper.findAll('h1').map((heading) => heading.text())).toEqual(['Trop de fiches consultées']);
        expect(wrapper.text()).toContain('Patientez une minute');
    });

    it('says it in english under /en', async () => {
        const wrapper = await mountWithPlugins(TooManyRequestsPage, { locale: 'en' });

        expect(wrapper.get('h1').text()).toBe('Too many sheets opened');
        expect(wrapper.find('a[href="/en"]').exists()).toBe(true);
    });

    it('keeps the error code out of the reading order, and the legacy palette out of the page', async () => {
        const wrapper = await mountWithPlugins(TooManyRequestsPage);

        expect(wrapper.find('[data-code]').attributes('aria-hidden')).toBe('true');
        expect(wrapper.html()).not.toMatch(LEGACY_PALETTE);
    });

    it('offers a way back to the home page', async () => {
        const wrapper = await mountWithPlugins(TooManyRequestsPage);

        expect(wrapper.findAll('a').map((link) => link.attributes('href'))).toEqual(['/']);
    });

    it('is rendered inside the application layout', () => {
        expect(TooManyRequestsPage.layout).toBe(AppLayout);
    });

    it('shows no accessibility violation that axe can detect', async () => {
        const wrapper = await mountWithPlugins(TooManyRequestsPage);

        await expectNoAxeViolations(wrapper.element);
    });
});
