import { describe, it, expect, vi } from 'vitest';

vi.mock('@inertiajs/vue3', () => ({
    Head: { name: 'Head', render: () => null },
    Link: { name: 'Link', props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ url: '/privacy', props: {} }),
    router: { visit: vi.fn(), on: vi.fn() },
}));

import PrivacyPage from './PrivacyPage.vue';
import { mountWithPlugins } from '../tests/helpers';

const meta = {
    title: 'Politique de confidentialité | WowPlanet',
    description: 'Confidentialité WowPlanet',
    ogTitle: 'Confidentialité',
    ogDescription: 'Confidentialité WowPlanet',
    ogImage: 'https://example.com/og.png',
    ogUrl: 'https://example.com/privacy',
    ogType: 'website',
    canonicalUrl: 'https://example.com/privacy',
    jsonLd: null,
};

function mountPrivacyPage() {
    return mountWithPlugins(PrivacyPage, { props: { meta } });
}

describe('PrivacyPage', () => {
    it('renders the privacy heading', async () => {
        const wrapper = await mountPrivacyPage();

        expect(wrapper.find('h1').text()).toContain('Politique de confidentialité');
    });

    it('contains RGPD rights section', async () => {
        const wrapper = await mountPrivacyPage();
        const text = wrapper.text();

        expect(text).toContain('Vos droits (RGPD)');
        expect(text).toContain("Droit d'accès");
        expect(text).toContain('Droit de suppression');
    });

    it('declares the theme preference cookie next to the technical ones', async () => {
        const wrapper = await mountPrivacyPage();
        const text = wrapper.text();

        expect(text).toContain('wowplanet-theme');
        expect(text).toContain('préférence de thème');
        expect(text).toContain('wowplanet-locale');
    });

    it('declares the Wowhead tooltips and the host that receives the visitor address', async () => {
        const wrapper = await mountPrivacyPage();
        const section = wrapper.find('#infobulles-wowhead');

        expect(section.text()).toContain('wow.zamimg.com');
        expect(section.text()).toContain('adresse IP');
    });

    it('declares the audience measurement, without cookie', async () => {
        const wrapper = await mountPrivacyPage();
        const section = wrapper.find('#mesure-daudience');

        expect(section.text()).toContain('Umami');
        expect(section.text()).toContain('aucun cookie');
    });

    it('no longer claims that nothing reaches a third party', async () => {
        const wrapper = await mountPrivacyPage();

        expect(wrapper.find('#transfert-de-donnees').text()).not.toContain('aucune donnée personnelle n\'est transmise à des tiers.');
        expect(wrapper.find('#transfert-de-donnees').text()).toContain('Wowhead');
    });

    it('dates the change of its text', async () => {
        const wrapper = await mountPrivacyPage();

        expect(wrapper.find('header time').attributes('datetime')).toBe('2027-01-01');
    });
});

describe('PrivacyPage about a known player', () => {
    const KEPT = {
        fr: ['identifiant numérique', 'BattleTag', 'jeton d\'accès', 'chiffré', 'liste de vos personnages', 'jours où vous visitez', 'connexions', 'appareils', 'favoris', 'tâches'],
        en: ['numeric Battle.net identifier', 'BattleTag', 'access token', 'encrypted', 'list of your World of Warcraft characters', 'days on which you visit', 'logins', 'devices', 'favourite', 'tasks'],
    };

    it.each(['fr', 'en'])('lists in %s everything kept about the player', async (locale) => {
        const text = (await mountWithPlugins(PrivacyPage, { locale, props: { meta } })).get('#donnees-collectees').text();

        KEPT[locale].forEach((item) => expect(text).toContain(item));
    });

    it.each([
        ['fr', 'tant que vous ne les supprimez pas', 'journaux techniques'],
        ['en', 'until you delete it', 'Technical logs'],
    ])('says in %s that the data stays until it is deleted, logs aside', async (locale, retention, logs) => {
        const text = (await mountWithPlugins(PrivacyPage, { locale, props: { meta } })).get('#duree-de-conservation').text();

        expect(text).toContain(retention);
        expect(text).toContain(logs);
    });

    it.each([
        ['fr', '/mon-compte/donnees'],
        ['en', '/en/my-account/donnees'],
    ])('leads in %s to the tab that deletes the data', async (locale, href) => {
        const wrapper = await mountWithPlugins(PrivacyPage, { locale, props: { meta } });

        expect(wrapper.find(`#vos-droits-rgpd a[href="${href}"]`).exists()).toBe(true);
    });

    it.each(['fr', 'en'])('declares in %s the cookie of a remembered login', async (locale) => {
        const text = (await mountWithPlugins(PrivacyPage, { locale, props: { meta } })).get('#cookies').text();

        expect(text).toContain('wowplanet_remember');
        expect(text).toContain('30');
    });
});

describe('PrivacyPage about the announcement on the expansions', () => {
    it.each([
        ['fr', 'Un cookie wowplanet-expansion-notice retient que vous avez fermé l’annonce sur les extensions, pour ne plus vous la montrer.'],
        ['en', 'A wowplanet-expansion-notice cookie remembers that you dismissed the announcement about expansions, so that it is not shown to you again.'],
    ])('declares in %s the cookie that remembers it was dismissed', async (locale, sentence) => {
        const text = (await mountWithPlugins(PrivacyPage, { locale, props: { meta } })).get('#cookies').text();

        expect(text.replace(/\s+/gu, ' ')).toContain(sentence);
    });
});

describe('PrivacyPage in english', () => {
    it('shows the policy in english and says the french version prevails', async () => {
        const wrapper = await mountWithPlugins(PrivacyPage, { locale: 'en', props: { meta } });

        expect(wrapper.get('h1').text()).toBe('Privacy policy');
        expect(wrapper.get('#vos-droits-rgpd h2').text()).toBe('5. Your rights (GDPR)');
        expect(wrapper.text()).toContain('The French version prevails');
        expect(wrapper.text()).not.toContain('Données collectées');
    });

    it('declares the language preference cookie', async () => {
        const wrapper = await mountWithPlugins(PrivacyPage, { locale: 'en', props: { meta } });

        expect(wrapper.get('#cookies').text()).toContain('wowplanet-locale');
    });
});
