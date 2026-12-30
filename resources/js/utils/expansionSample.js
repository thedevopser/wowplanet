import { ELEMENT_TYPES, elementType, expansionLabel, producedAt } from './expansionReport';

export const RIGHT = 'right';
export const WRONG = 'wrong';

export const ALLOWED_ERRORS = 2;

const counted = (count, word) => `${count} ${word}${count > 1 ? 's' : ''}`;

export const answerKey = ({ type, id }) => `${type}:${id}`;

export function sampleTally(items, answers) {
    const count = (expected) => items.filter((item) => answers[answerKey(item)] === expected).length;
    const right = count(RIGHT);
    const wrong = count(WRONG);

    return { total: items.length, checked: right + wrong, right, wrong };
}

/**
 * The third error settles it, whatever is left to check.
 */
export function sampleVerdict({ total, checked, wrong }) {
    if (wrong > ALLOWED_ERRORS) {
        return { state: 'stop', label: `Arrêt : plus de ${ALLOWED_ERRORS} erreurs` };
    }

    return checked === total ? { state: 'held', label: 'Seuil tenu' } : { state: 'pending', label: `${total - checked} à contrôler` };
}

export const checkedLabel = ({ total, checked }) => `${counted(checked, 'contrôlé')} sur ${total}`;

export const answersLabel = ({ right, wrong }) => `${counted(right, 'juste')}, ${counted(wrong, 'erreur')}`;

/**
 * The text the maintainer pastes in the notes of the project.
 */
export function sampleReport({ report, items, answers, names }) {
    const tally = sampleTally(items, answers);
    const types = ELEMENT_TYPES.map(({ value, label }) => {
        const { right, total } = sampleTally(items.filter(({ type }) => type === value), answers);

        return `${label} ${right}/${total}`;
    });
    const errors = items
        .filter((item) => answers[answerKey(item)] === WRONG)
        .map((item) => `- ${elementType(item.type).singular} ${item.id}, ${item.name}, proposé ${expansionLabel(item.proposed, names)}`);

    return [
        `Contrôle de l’échantillon, rapport du ${producedAt(report.createdAt)}, preuves ${report.fingerprint}`,
        `${checkedLabel(tally)} : ${answersLabel(tally)}. ${sampleVerdict(tally).label}.`,
        types.join(', '),
        ...(errors.length > 0 ? ['Erreurs :', ...errors] : []),
    ].join('\n');
}
