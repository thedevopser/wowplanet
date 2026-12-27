// A full page load, never an Inertia visit: the route answers with a redirect to Battle.net.
export const LOGIN_URL = '/auth/blizzard/redirect';

const DEFAULT_LOCALE = 'fr';

const HOME_PATHS = ['/', '/en'];

// The keys of ListingCollection on the server, one per database list page.
const DATABASE_LISTS = {
    DatabaseMountsPage: 'mounts',
    DatabasePetsPage: 'pets',
    DatabaseDecorsPage: 'decors',
    DatabaseTransmogPage: 'appearances',
    DatabaseAchievementsPage: 'achievements',
    DatabaseQuestsPage: 'quests',
    DatabaseProfessionsPage: 'recipes',
};

const ORIGINS = {
    DatabaseIndexPage: 'database',
    CharacterPage: 'character',
    CharacterGatePage: 'character',
    AccountPage: 'account',
    AccountSignInPage: 'account',
};

// Where a login starts from, as the server records it, and the page to come back to. The home
// page names no return: a login started there leads to the account hub.
export function loginOrigin(component, url) {
    if (HOME_PATHS.includes(url.split('?')[0])) {
        return {};
    }

    if (component in DATABASE_LISTS) {
        return { from: 'database', list: DATABASE_LISTS[component], return: url };
    }

    return component in ORIGINS ? { from: ORIGINS[component], return: url } : { return: url };
}

// The only value the server reads as a login to remember.
const REMEMBERED = '1';

// The server brings the player back to the language the login started from.
export function loginUrl(locale, origin = {}) {
    const query = new URLSearchParams(Object.entries({
        lang: locale === DEFAULT_LOCALE ? undefined : locale,
        from: origin.from,
        list: origin.list,
        trigger: origin.trigger,
        remember: origin.remember ? REMEMBERED : undefined,
        return: origin.return,
    }).filter(([, value]) => value !== undefined));

    return query.size === 0 ? LOGIN_URL : `${LOGIN_URL}?${query}`;
}

// The value of BlizzardAccess on the server for a player whose account can no longer be read.
const EXPIRED_ACCESS = 'expired';

export function hasExpiredAccess(auth) {
    return auth?.blizzardAccess === EXPIRED_ACCESS;
}
