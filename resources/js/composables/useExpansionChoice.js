import { computed } from 'vue';
import { useCharacterStore } from '../stores/character';
import { isOffered } from '../utils/expansions';
import { useQueryParam } from './useQueryParam';

/**
 * The expansion a tab of the sheet shows, kept in the address. An address that asks for the
 * unclassified group where there is none opens the latest expansion.
 */
export function useExpansionChoice(collections, collectionType) {
    const store = useCharacterStore();
    const requested = useQueryParam('extension', String(store.latestExpansionId));

    return computed({
        get: () => {
            const expansionId = Number(requested.value);

            return isOffered(expansionId, collections(), collectionType) ? expansionId : store.latestExpansionId;
        },
        set: (expansionId) => {
            requested.value = String(expansionId);
        },
    });
}
