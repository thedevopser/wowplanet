import { describe, it, expect, vi } from 'vitest';

vi.mock('@inertiajs/vue3', () => ({
    Head: { name: 'Head', render: () => null },
    Link: { name: 'Link', props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => ({ url: '/faq', props: {} }),
    router: { visit: vi.fn(), on: vi.fn() },
}));

import FaqPage from './FaqPage.vue';
import { mountWithPlugins } from '../tests/helpers';
import { expectNoAxeViolations } from '../tests/axe';

const meta = {
    title: 'FAQ - Questions fréquentes | WowPlanet',
    description: 'FAQ WowPlanet',
    ogTitle: 'FAQ',
    ogDescription: 'FAQ WowPlanet',
    ogImage: 'https://example.com/og.png',
    ogUrl: 'https://example.com/faq',
    ogType: 'website',
    canonicalUrl: 'https://example.com/faq',
    jsonLd: null,
};

const counts = { mounts: 1687, achievements: 8706, quests: 22120, pets: 2134, decors: 2508 };

const scoreDimensions = ['quests', 'achievements', 'reputations', 'raids', 'mounts', 'transmog', 'pets', 'decor', 'professions'];

const props = { meta, counts, scoreDimensions };

function mountFaqPage(overrides = {}) {
    return mountWithPlugins(FaqPage, { props: { ...props, ...overrides } });
}

const roundedFigure = /\d[\d\s,.]*\+/u;

describe('FaqPage', () => {
    it('renders the FAQ heading', async () => {
        const wrapper = await mountFaqPage();

        expect(wrapper.find('h1').text()).toContain('Foire aux questions');
    });

    it('contains the six FAQ questions', async () => {
        const wrapper = await mountFaqPage();
        const text = wrapper.text();

        expect(text).toContain('Qu’est-ce que WowPlanet');
        expect(text).toContain('Comment importer mes personnages');
        expect(text).toContain('score compte');
        expect(text).toContain('Comment sont datées les extensions');
        expect(text).toContain('sans se connecter');
        expect(text).toContain('tâches');
    });

    it('contains a link to the database', async () => {
        const wrapper = await mountFaqPage();
        const dbLink = wrapper.find('a[href="/base-de-donnees"]');

        expect(dbLink.exists()).toBe(true);
    });

    it('contains a link to Discord', async () => {
        const wrapper = await mountFaqPage();
        const discordLink = wrapper.find('a[href="https://discord.gg/wa49gGF8cr"]');

        expect(discordLink.exists()).toBe(true);
    });

    it('no longer promises a character search bar', async () => {
        const wrapper = await mountFaqPage();

        expect(wrapper.text()).not.toContain('barre de recherche');
    });

    it('says a character sheet is only visible to its owner', async () => {
        const wrapper = await mountFaqPage();

        expect(wrapper.text()).toContain('La fiche d’un personnage n’est visible que de son propriétaire.');
        expect(wrapper.text()).not.toContain('fiche publique');
    });

    it('lists the daily, weekly and monthly task frequencies', async () => {
        const wrapper = await mountFaqPage();
        const text = wrapper.text();

        expect(text).toContain('Quotidiennes');
        expect(text).toContain('Hebdomadaires');
        expect(text).toContain('Mensuelles');
        expect(text).toContain('le 1er de chaque mois');
    });

    it('announces the task resets at 4am UTC, as Blizzard resets Europe, with the hour in Paris', async () => {
        const wrapper = await mountFaqPage();
        const text = wrapper.text();

        expect(text).toContain('chaque jour à 4 h UTC');
        expect(text).toContain('chaque mercredi à 4 h UTC');
        expect(text).toContain('le 1er de chaque mois à 4 h UTC');
        expect(text).toContain('5 h à Paris en hiver, 6 h en été');
        expect(text).not.toContain('5h du matin');
    });

    it('lays its lists out on a single column on a phone', async () => {
        const wrapper = await mountFaqPage();
        const lists = wrapper.findAll('ul').filter((list) => list.classes().some((name) => name.includes('columns-')));

        expect(lists.length).toBeGreaterThan(0);
        lists.forEach((list) => {
            expect(list.classes()).not.toContain('columns-2');
            expect(list.classes()).toContain('sm:columns-3');
        });
    });

    it('announces the counts of the database, not rounded figures', async () => {
        const wrapper = await mountFaqPage();
        const text = wrapper.get('#quest-ce-que-wowplanet').text();
        const format = (count) => count.toLocaleString('fr');

        expect(text).toContain(`Montures (${format(1687)})`);
        expect(text).toContain(`Mascottes (${format(2134)})`);
        expect(text).toContain(`Hauts-faits (${format(8706)})`);
        expect(text).toContain(`Quêtes (${format(22120)})`);
        expect(wrapper.text()).not.toMatch(roundedFigure);
    });

    it('counts and names the dimensions the score is computed on', async () => {
        const wrapper = await mountFaqPage({ scoreDimensions: ['quests', 'raids', 'transmog'] });
        const section = wrapper.get('#quest-ce-que-le-score');

        expect(section.text()).toContain('sur 3\u00a0dimensions');
        expect(section.findAll('[data-score-dimension]').map((item) => item.text())).toEqual(['Quêtes', 'Raids', 'Garde-robe']);
    });

    it('leaves the method of the score to the about page', async () => {
        const wrapper = await mountFaqPage();
        const method = wrapper.get('#quest-ce-que-le-score [data-score-method]');

        expect(method.get('a').attributes('href')).toBe('/a-propos#score');
        expect(wrapper.get('#quest-ce-que-le-score').text()).not.toContain('redistribu');
    });

    it('shows no accessibility violation that axe can detect', async () => {
        const wrapper = await mountFaqPage();

        await expectNoAxeViolations(wrapper.element);
    });
});

describe('FaqPage about the expansions', () => {
    const SECTION = '#comment-sont-datees-les-extensions';
    const spaced = (text) => text.replace(/\s+/gu, ' ');

    it.each([
        ['fr', 'Comment sont datées les extensions ?', 'rangé dans l’extension qui l’a ajouté au jeu', 'AllTheThings', '« Non classé »'],
        ['en', 'How are expansions dated?', 'listed under the expansion that added it to the game', 'AllTheThings', '“Uncategorized”'],
    ])('explains in %s how they are dated, after the score, with its entry in the table of contents', async (locale, title, ...extracts) => {
        const wrapper = await mountWithPlugins(FaqPage, { locale, props });
        const section = wrapper.get(SECTION);

        expect(spaced(section.get('h2').text())).toBe(title);
        extracts.forEach((extract) => expect(spaced(section.text())).toContain(extract));
        expect(section.element.previousElementSibling.id).toBe('quest-ce-que-le-score');
        expect(spaced(wrapper.get(`a[href="${SECTION}"]`).text())).toBe(title);
    });

    it.each([
        ['fr', 'Pourquoi les totaux par extension ont changé :', 'tout ce que vous avez accompli reste acquis.'],
        ['en', 'Why the totals per expansion have changed:', 'everything you have completed still counts.'],
    ])('explains in %s why the totals changed, only while a reclassification is in force', async (locale, title, ending) => {
        const before = await mountWithPlugins(FaqPage, { locale, props });
        const after = await mountWithPlugins(FaqPage, { locale, props: { ...props, hasReclassification: true } });

        expect(before.find(`${SECTION} [role="note"]`).exists()).toBe(false);
        const text = spaced(after.get(`${SECTION} [role="note"]`).text());
        expect(text).toContain(title);
        expect(text).toContain(ending);
    });
});

describe('FaqPage in english', () => {
    it('answers in english, with the table of contents in english', async () => {
        const wrapper = await mountWithPlugins(FaqPage, { locale: 'en', props });

        expect(wrapper.get('h1').text()).toBe('Frequently asked questions');
        expect(wrapper.get('#quest-ce-que-wowplanet h2').text()).toBe('What is WowPlanet?');
        expect(wrapper.find('a[href="/en/database"]').exists()).toBe(true);
        expect(wrapper.text()).not.toContain('Qu’est-ce que WowPlanet');
    });

    it('announces the counts of the database and the dimensions of the score in english', async () => {
        const wrapper = await mountWithPlugins(FaqPage, { locale: 'en', props });
        const format = (count) => count.toLocaleString('en');

        expect(wrapper.get('#quest-ce-que-wowplanet').text()).toContain(`Mounts (${format(1687)})`);
        expect(wrapper.get('#quest-ce-que-wowplanet').text()).toContain(`Quests (${format(22120)})`);
        expect(wrapper.get('#quest-ce-que-le-score').text()).toContain('over 9 dimensions');
        expect(wrapper.findAll('[data-score-dimension]').map((item) => item.text())).toContain('Appearances');
        expect(wrapper.text()).not.toMatch(roundedFigure);
    });

    it('leaves the method of the score to the english about page', async () => {
        const wrapper = await mountWithPlugins(FaqPage, { locale: 'en', props });

        expect(wrapper.get('#quest-ce-que-le-score [data-score-method] a').attributes('href')).toBe('/en/about#score');
    });
});
