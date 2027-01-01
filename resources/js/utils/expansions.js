// Mirror of ExpansionId::UNCLASSIFIED, the group of what nothing dates.
export const UNCLASSIFIED_EXPANSION = 99;

/**
 * The group is not an expansion: it is only offered where it holds something.
 */
export function isOffered(expansionId, collections, collectionType) {
    return expansionId !== UNCLASSIFIED_EXPANSION || (collections[expansionId]?.[collectionType]?.total ?? 0) > 0;
}

/**
 * Sorts the latest expansion first and the unclassified group last.
 */
export function compareLatestFirst(first, second) {
    if (first === UNCLASSIFIED_EXPANSION || second === UNCLASSIFIED_EXPANSION) {
        return first - second;
    }

    return second - first;
}
