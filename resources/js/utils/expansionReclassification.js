const HTTP_TOO_MANY_REQUESTS = 429;

const WARNING = 'warning';
const DANGER = 'danger';

const NOT_UNDOABLE = 'not_undoable';

const REFUSALS = Object.freeze({
    report_missing: { tone: WARNING, title: 'Produisez d’abord un rapport.', detail: 'Le reclassement applique ce que le dernier rapport propose.' },
    report_outdated: { tone: WARNING, title: 'Le dernier rapport ne correspond plus aux preuves présentes.', detail: 'Produisez un nouveau rapport et relisez ses écarts avant de reclasser.' },
    import_running: { tone: WARNING, title: 'Un import est en cours.', detail: 'Le reclassement et l’annulation se lancent une fois l’import terminé.' },
    evidence_unreadable: { tone: DANGER, title: 'Reclassement impossible : fichier de preuves absent ou illisible.' },
    [NOT_UNDOABLE]: { tone: WARNING, title: 'Ce reclassement ne s’annule plus.', detail: 'Il a déjà été annulé, ou un autre l’a remplacé.' },
    busy: { tone: WARNING, title: 'Le catalogue est occupé par une autre écriture.', detail: 'Rien n’a changé. Réessayez dans un instant.' },
});

export const TOO_MANY_REQUESTS = Object.freeze({ reason: 'too_many_requests', tone: WARNING, title: 'Trop de demandes.', detail: 'Réessayez dans un instant.' });

export const STALE_STATE = Object.freeze({ reason: 'stale', tone: WARNING, title: 'L’état affiché n’a pas pu être relu.', detail: 'Rechargez la page.' });

export const refusalNotice = ({ reason, file = null }) => ({ reason, file, ...REFUSALS[reason] });

const notUndoable = (isStateRead) => {
    const notice = refusalNotice({ reason: NOT_UNDOABLE });

    return { ...notice, detail: `${notice.detail} ${isStateRead ? 'L’état affiché vient d’être relu.' : 'Rechargez la page.'}` };
};

const unknownResult = (isStateRead) => ({
    reason: 'unknown',
    tone: DANGER,
    title: 'Le serveur n’a pas confirmé le résultat.',
    detail: isStateRead
        ? 'L’état affiché vient d’être relu : vérifiez la date du dernier reclassement avant de recommencer.'
        : 'Rechargez la page avant de recommencer.',
});

/**
 * Reading the page again would spend one more request, and replace it by the refusal.
 */
export const isOutOfRequests = (error) => error.response?.status === HTTP_TOO_MANY_REQUESTS;

/**
 * What to say of a request that failed. Without a reason of the server, it may have succeeded.
 */
export function failureNotice(error, isStateRead) {
    const { reason, file } = error.response?.data ?? {};

    if (reason === NOT_UNDOABLE) {
        return notUndoable(isStateRead);
    }

    return Object.hasOwn(REFUSALS, reason) ? refusalNotice({ reason, file }) : unknownResult(isStateRead);
}
