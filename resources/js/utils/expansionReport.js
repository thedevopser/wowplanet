import { wowheadLink, wowheadSearch } from './wowhead';

const PAGE_PATH = '/admin/expansions';
const PERCENT = 100;

export const SUMMARY_VIEW = 'summary';
export const CHANGES_VIEW = 'changes';
export const DEFAULT_NATURE = 'moved';
export const OFF_TIER_NATURE = 'off_tier';
export const DEFAULT_SUMMARY_TYPE = 'quest';
export const MISSING_DATA = 'Ce rapport ne contient pas ces données. Produisez-en un nouveau.';

// The types in the order of the report, with the kind of page Wowhead keeps for each.
export const ELEMENT_TYPES = Object.freeze([
    { value: 'quest', label: 'Quêtes', singular: 'Quête', page: 'quest' },
    { value: 'achievement', label: 'Hauts faits', singular: 'Haut fait', page: 'achievement' },
    { value: 'appearance', label: 'Garde-robe', singular: 'Garde-robe', page: 'item' },
    { value: 'mount', label: 'Montures', singular: 'Monture', page: 'spell' },
    { value: 'pet', label: 'Mascottes', singular: 'Mascotte', page: 'npc' },
    { value: 'recipe', label: 'Recettes', singular: 'Recette', page: 'spell' },
]);

const DEFAULTS = Object.freeze({ view: SUMMARY_VIEW, nature: DEFAULT_NATURE, page: 1 });

const ORIGINS = Object.freeze({
    client: 'premier client',
    spell: 'sort, client',
    item: 'objet, client',
    item_expansion: 'extension de l’objet, client',
    category: 'catégorie du haut fait, client',
});

const formatNumber = (value, options) => value.toLocaleString('fr-FR', options);

/**
 * A share of what is missing is rounded up, so that zero is only shown when nothing is.
 */
export function shareRoundedUp(part, total) {
    const share = total === 0 ? 0 : Math.ceil((part * PERCENT * PERCENT) / total) / PERCENT;

    return `${formatNumber(share, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} %`;
}

export function isInvalidExpansion(value, names) {
    return value !== null && !Object.hasOwn(names, value);
}

export function expansionLabel(value, names) {
    if (value === null) {
        return 'Sans extension';
    }

    return isInvalidExpansion(value, names) ? `Invalide (${formatNumber(value).replace('-', '−')})` : names[value];
}

export function clientLabel(version) {
    return version.split('.').slice(0, 3).join('.');
}

export function originLabel({ source, method, version }) {
    if (source === 'tier') {
        return 'Palier de métier';
    }

    return source === 'blizzard' ? `Blizzard · ${ORIGINS[method]} ${clientLabel(version)}` : 'Aucune preuve';
}

export const elementType = (type) => ELEMENT_TYPES.find(({ value }) => value === type);

export function elementUrl({ type, name, wowheadId }) {
    return wowheadLink(wowheadId === null ? wowheadSearch(name) : `${elementType(type).page}=${wowheadId}`);
}

/**
 * The address of a view of the report. What is worth its default stays out of it.
 */
export function reportUrl({ view, type, nature, from, to, page } = {}) {
    const parameters = Object.entries({ view, type, nature, from, to, page })
        .filter(([name, value]) => value !== null && value !== undefined && value !== DEFAULTS[name])
        .map(([name, value]) => [name, String(value)]);

    return parameters.length === 0 ? PAGE_PATH : `${PAGE_PATH}?${new URLSearchParams(parameters)}`;
}
