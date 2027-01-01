import { wowheadLink, wowheadSearch } from './wowhead';

const PAGE_PATH = '/admin/expansions';
const PERCENT = 100;

export const SUMMARY_VIEW = 'summary';
export const CHANGES_VIEW = 'changes';
export const DISAGREEMENTS_VIEW = 'disagreements';
export const DRAENOR_LEGION_VIEW = 'draenor-legion';
export const SAMPLE_VIEW = 'sample';
export const SEARCH_VIEW = 'search';
export const DIFFERENT_SCOPE = 'different';
export const ALL_SCOPE = 'all';
export const DEFAULT_NATURE = 'moved';
export const OFF_TIER_NATURE = 'off_tier';
export const DEFAULT_TYPE = 'quest';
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

// The types whose origin the catalogue records.
export const ORIGIN_TYPES = Object.freeze(ELEMENT_TYPES.filter(({ value }) => ['quest', 'achievement', 'recipe'].includes(value)));

const DEFAULTS = Object.freeze({ view: SUMMARY_VIEW, nature: DEFAULT_NATURE, scope: DIFFERENT_SCOPE, page: 1 });

const ORIGINS = Object.freeze({
    client: 'premier client',
    spell: 'sort, client',
    item: 'objet, client',
    item_expansion: 'extension de l’objet, client',
    category: 'catégorie du haut fait, client',
});

const formatNumber = (value, options) => value.toLocaleString('fr-FR', options);

const share = (part, total, round) => {
    const rounded = total === 0 ? 0 : round((part * PERCENT * PERCENT) / total) / PERCENT;

    return `${formatNumber(rounded, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}\u202f%`;
};

/**
 * A share of what is missing is rounded up, so that zero is only shown when nothing is.
 */
export const shareRoundedUp = (part, total) => share(part, total, Math.ceil);

/**
 * A share of what is proved is rounded down, so that a hundred is only shown when everything is.
 */
export const shareRoundedDown = (part, total) => share(part, total, Math.floor);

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

/**
 * ATT spells the patch 4.0.3 as 40003.
 */
export function patchLabel(patch) {
    return [Math.floor(patch / 10000), Math.floor(patch / 100) % 100, patch % 100].join('.');
}

export const blizzardProof = ({ method, version }) => `${ORIGINS[method]} ${clientLabel(version)}`;

export const attProof = ({ attPatch }) => (attPatch === null ? 'aucune date' : `patch ${patchLabel(attPatch)}`);

export function originLabel(element) {
    switch (element.source) {
        case 'tier':
            return 'Palier de métier';
        case 'blizzard':
            return `Blizzard · ${blizzardProof(element)}`;
        case 'att':
            return `ATT · ${attProof(element)}`;
        case 'identifier_order':
            return 'Ordre des identifiants';
        default:
            return 'Aucune preuve';
    }
}

export function producedAt(createdAt) {
    const date = new Date(createdAt);
    const time = date.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });

    return `${date.toLocaleDateString('fr-FR')} à ${time}`;
}

export function countLabel({ total, perPage }) {
    const counted = `${formatNumber(total)} élément${total > 1 ? 's' : ''}`;

    return total > perPage ? `${counted}, ${perPage} par page` : counted;
}

export const elementType = (type) => ELEMENT_TYPES.find(({ value }) => value === type);

export function elementUrl({ type, name, wowheadId }) {
    return wowheadLink(wowheadId === null ? wowheadSearch(name) : `${elementType(type).page}=${wowheadId}`);
}

/**
 * The address of a view of the report. What is worth its default stays out of it.
 */
export function reportUrl({ view, search, type, nature, from, to, scope, page } = {}) {
    const parameters = Object.entries({ view, search, type, nature, from, to, scope, page })
        .filter(([name, value]) => value !== null && value !== undefined && value !== DEFAULTS[name])
        .map(([name, value]) => [name, String(value)]);

    return parameters.length === 0 ? PAGE_PATH : `${PAGE_PATH}?${new URLSearchParams(parameters)}`;
}
