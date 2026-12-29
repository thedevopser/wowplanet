const PAGE_PATH = '/admin/expansions';
const PERCENT = 100;

export const SUMMARY_VIEW = 'summary';
export const CHANGES_VIEW = 'changes';
export const DEFAULT_NATURE = 'moved';

const DEFAULTS = Object.freeze({ view: SUMMARY_VIEW, nature: DEFAULT_NATURE, page: 1 });

const ORIGINS = Object.freeze({
    client: (version) => `Blizzard · premier client ${clientLabel(version)}`,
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
    return source === 'blizzard' ? ORIGINS[method](version) : 'Aucune preuve';
}

/**
 * The address of a view of the report. What is worth its default stays out of it.
 */
export function reportUrl({ view, nature, from, to, page } = {}) {
    const parameters = Object.entries({ view, nature, from, to, page })
        .filter(([name, value]) => value !== null && value !== undefined && value !== DEFAULTS[name])
        .map(([name, value]) => [name, String(value)]);

    return parameters.length === 0 ? PAGE_PATH : `${PAGE_PATH}?${new URLSearchParams(parameters)}`;
}
