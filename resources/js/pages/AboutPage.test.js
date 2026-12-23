import { describe, it, expect, vi } from 'vitest';

vi.mock('@inertiajs/vue3', () => ({
    Head: { name: 'Head', render: () => null },
    Link: { name: 'Link', props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ url: '/a-propos', props: {} }),
    router: { visit: vi.fn(), on: vi.fn() },
}));

import AboutPage from './AboutPage.vue';
import { mountWithPlugins } from '../tests/helpers';
import { expectNoAxeViolations } from '../tests/axe';

const meta = {
    title: 'À propos | WowPlanet',
    description: 'À propos de WowPlanet',
    ogTitle: 'À propos',
    ogDescription: 'À propos de WowPlanet',
    ogImage: 'https://example.com/og.png',
    ogUrl: 'https://example.com/a-propos',
    ogType: 'website',
    canonicalUrl: 'https://example.com/a-propos',
    jsonLd: null,
};

const scoreWeights = [
    { dimension: 'quests', weight: 0.13 },
    { dimension: 'achievements', weight: 0.2 },
    { dimension: 'decor', weight: 0.07 },
];

function mountAboutPage(overrides = {}, locale = 'fr') {
    return mountWithPlugins(AboutPage, { props: { meta, scoreWeights, lastImport: '2026-12-10T10:15:00+00:00', ...overrides }, locale });
}

const weightRows = (wrapper) => wrapper.findAll('[data-score-weight]').map((row) => row.text().replace(/\s+/gu, ' '));

describe('AboutPage', () => {
    it('opens on its own heading', async () => {
        const wrapper = await mountAboutPage();

        expect(wrapper.find('h1').text()).toBe('À propos de WowPlanet');
    });

    it('says the site is an unofficial fan site unrelated to Blizzard', async () => {
        const wrapper = await mountAboutPage();
        const publisher = wrapper.find('section#publisher');

        expect(publisher.text()).toContain('site de fan non officiel');
        expect(publisher.text()).toContain('Blizzard Entertainment');
        expect(publisher.findAll('p').length).toBeGreaterThan(1);
    });

    it('names each source the data comes from', async () => {
        const wrapper = await mountAboutPage();
        const sources = wrapper.find('section#data-sources').text();

        expect(sources).toContain('API Blizzard');
        expect(sources).toContain('wago.tools');
        expect(sources).toContain('Wowhead');
        expect(sources).not.toContain('SimpleArmory');
    });

    it('dates the database from the last successful import, in the language of the page', async () => {
        const wrapper = await mountAboutPage();
        const time = wrapper.find('section#data-sources time');

        expect(time.attributes('datetime')).toBe('2026-12-10T10:15:00+00:00');
        expect(time.text()).toBe('10 décembre 2026');
    });

    it('keeps quiet about the synchronisation date before any successful import', async () => {
        const wrapper = await mountAboutPage({ lastImport: null });

        expect(wrapper.find('[data-last-import]').exists()).toBe(false);
    });

    it('lists each dimension of the score with its weight, in the order received', async () => {
        const wrapper = await mountAboutPage();

        expect(weightRows(wrapper)).toEqual(['Quêtes 13 %', 'Hauts-faits 20 %', 'Décorations 7 %']);
    });

    it('points each entry of its table of contents to a section of the page', async () => {
        const wrapper = await mountAboutPage();
        const targets = wrapper.findAll('nav[aria-label="Sommaire"] a').map((link) => link.attributes('href').slice(1));
        const sections = wrapper.findAll('article section').map((section) => section.attributes('id'));

        expect(targets).toEqual(['publisher', 'data-sources', 'score']);
        expect(targets).toEqual(sections);
    });

    it('has no accessibility violation', async () => {
        const wrapper = await mountAboutPage({}, 'fr');

        await expectNoAxeViolations(wrapper.element);
    });
});

describe('AboutPage in english', () => {
    it('reads in english, weights and date included', async () => {
        const wrapper = await mountAboutPage({}, 'en');

        expect(wrapper.find('h1').text()).toBe('About WowPlanet');
        expect(wrapper.find('section#publisher').text()).toContain('unofficial fan site');
        expect(wrapper.find('section#data-sources time').text()).toBe('December 10, 2026');
        expect(weightRows(wrapper)).toEqual(['Quests 13%', 'Achievements 20%', 'Decor 7%']);
    });
});
