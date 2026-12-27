import { describe, it, expect, vi } from 'vitest';

vi.mock('@inertiajs/vue3', () => ({
    Head: { name: 'Head', template: '<div data-head><slot /></div>' },
    Link: { name: 'Link', props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ url: '/character/hyjal/thrall', component: 'CharacterGatePage', props: {} }),
}));

import AppLayout from '../layouts/AppLayout.vue';
import { mountWithPlugins } from '../tests/helpers';
import CharacterGatePage from './CharacterGatePage.vue';

const meta = {
    title: 'Fiche réservée à son propriétaire | WowPlanet',
    description: 'Connectez-vous avec Battle.net.',
    ogTitle: 'Fiche réservée à son propriétaire | WowPlanet',
    ogDescription: 'Connectez-vous avec Battle.net.',
    ogImage: 'https://example.com/images/og-default.png',
    ogUrl: 'https://example.com/character/hyjal/thrall',
    ogType: 'website',
    canonicalUrl: 'https://example.com/character/hyjal/thrall',
};

describe('CharacterGatePage', () => {
    it('invites a visitor to log in, with the metadata of the invitation', async () => {
        const wrapper = await mountWithPlugins(CharacterGatePage, { props: { variant: 'anonymous', meta } });

        expect(wrapper.get('h1').text()).toBe('Les fiches sont réservées à leur propriétaire');
        expect(wrapper.get('[data-head] title').text()).toBe(meta.title);
        expect(wrapper.get('[data-head] meta[property="og:image"]').attributes('content')).toBe(meta.ogImage);
    });

    it('refuses another player and offers the characters of the account', async () => {
        const wrapper = await mountWithPlugins(CharacterGatePage, {
            props: {
                variant: 'refused',
                meta,
                character: { name: 'Thrall', realm: 'Hyjal' },
                ownCharacters: [{ name: 'Arthas', realm: 'Hyjal', realmSlug: 'hyjal', level: 90, classId: 6 }],
            },
        });

        expect(wrapper.text()).toContain('Thrall (Hyjal)');
        expect(wrapper.text()).toContain('Arthas');
    });

    it('is rendered inside the application layout', () => {
        expect(CharacterGatePage.layout).toBe(AppLayout);
    });
});
