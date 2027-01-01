import { attProof, blizzardProof, clientLabel, expansionLabel } from './expansionReport';

const MIN_LETTERS = 2;
const IDENTIFIER = /^\d+$/;
const ATT_METHOD = 'oldest_patch';

/**
 * One letter would list the whole catalogue, one digit is already an identifier.
 */
export function isSearchable(text) {
    const searched = text.trim();

    return searched.length >= MIN_LETTERS || IDENTIFIER.test(searched);
}

const proofOf = ({ method, version, patch }) => (method === ATT_METHOD
    ? `ATT · ${attProof({ attPatch: patch })}`
    : `Blizzard · ${blizzardProof({ method, version })}`);

const arrivalLine = (origin, names) => (origin.arrival === null
    ? 'Arrivée : aucune date'
    : `Arrivée en ${expansionLabel(origin.arrival, names)} · ${proofOf(origin)}`);

const tierLine = ({ origin, profession }) => `Palier de métier n° ${origin.tierId} · ${profession}`;

function recipeOrigin(recipe, names) {
    const { origin } = recipe;
    const arrival = arrivalLine(origin, names);

    if (origin.source === 'tier') {
        return [tierLine(recipe), arrival];
    }

    // Blizzard gives the tier zero to a recipe outside any tier.
    return ['Aucune preuve', origin.tierId ? `${tierLine(recipe)}, sans extension connue` : 'Blizzard ne donne pas de palier', arrival];
}

/**
 * The evidence recorded for an element, main line first.
 */
export function recordedOrigin(element, names) {
    const { type, origin } = element;

    if (origin === null) {
        return ['Non enregistrée'];
    }

    if (type === 'recipe') {
        return recipeOrigin(element, names);
    }

    switch (origin.source) {
        case 'blizzard':
        case 'att':
            return [proofOf(origin)];
        case 'identifier_order':
            return [`Ordre des identifiants · catégorie lue dans le client ${clientLabel(origin.version)}`];
        default:
            return ['Aucune preuve'];
    }
}
