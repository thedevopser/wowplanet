// @vitest-environment node
import { readdirSync, readFileSync } from 'node:fs';
import { join, relative, resolve } from 'node:path';
import { beforeAll, describe, it, expect } from 'vitest';
import { I18n } from 'laravel-vue-i18n';
import { renderPage } from './renderPage';

const RENDERED_DIRS = ['components', 'composables', 'i18n', 'layouts', 'pages', 'stores', 'utils'];
// These helpers read the instance shared by the whole process: on the server, the first call
// registers an empty english language for every later request.
const SHARED_INSTANCE_IMPORT = /import\s*\{[^}]*\b(?:trans|wTrans|transChoice|wTransChoice|trans_choice|loadLanguageAsync|getActiveLanguage|isLoaded|currentLocale)\b[^}]*\}\s*from\s*'laravel-vue-i18n'/;
const RAW_KEYS = /\b(?:home\.title|home\.intro|nav\.login|locale\.menu)\b/;

function homePage(locale) {
    const root = locale === 'en' ? 'https://wowplanet.fr/en' : 'https://wowplanet.fr';

    return {
        component: 'HomePage',
        url: locale === 'en' ? '/en' : '/',
        version: '1',
        props: {
            errors: {},
            auth: { isAuthenticated: false, isAdmin: false, battletag: '' },
            theme: 'system',
            locale,
            alternateUrls: { fr: 'https://wowplanet.fr', en: 'https://wowplanet.fr/en' },
            localeSuggestion: null,
            flash: { success: null, error: null, authRequired: false },
            meta: { title: 'WowPlanet', description: 'WowPlanet', canonicalUrl: root, ogUrl: root, ogType: 'website' },
            counts: {},
        },
    };
}

async function headingOf(locale) {
    const { body } = await renderPage(homePage(locale));

    return { body, heading: body.match(/<h1[^>]*>([^<]*)</)?.[1] };
}

// The test setup preloads both languages; a fresh rendering server starts with none.
beforeAll(() => {
    I18n.loaded = [];
});

describe('server-side rendering of a page', () => {
    it('renders the english texts of a page served after a french one', async () => {
        await headingOf('fr');

        const { body, heading } = await headingOf('en');

        expect(heading).toBe('Track your World of Warcraft progress');
        expect(body).not.toMatch(RAW_KEYS);
    });

    it('renders the french texts of a page served after an english one', async () => {
        await headingOf('en');

        const { body, heading } = await headingOf('fr');

        expect(heading).toBe('Suivez votre progression World of Warcraft');
        expect(body).not.toMatch(RAW_KEYS);
    });

    it('keeps each language to its own request when both are rendered at once', async () => {
        const [french, english] = await Promise.all([headingOf('fr'), headingOf('en')]);

        expect(french.heading).toBe('Suivez votre progression World of Warcraft');
        expect(english.heading).toBe('Track your World of Warcraft progress');
    });
});

function sourcesUnder(dir) {
    return readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
        const path = join(dir, entry.name);
        if (entry.isDirectory()) {
            return sourcesUnder(path);
        }

        return /\.(?:vue|js)$/.test(entry.name) && !entry.name.endsWith('.test.js') ? [path] : [];
    });
}

describe('code rendered on the server', () => {
    it('translates through the instance of its own application', () => {
        const sharing = RENDERED_DIRS
            .flatMap((dir) => sourcesUnder(resolve(__dirname, dir)))
            .filter((path) => SHARED_INSTANCE_IMPORT.test(readFileSync(path, 'utf8')))
            .map((path) => relative(__dirname, path));

        expect(sharing).toEqual([]);
    });
});
