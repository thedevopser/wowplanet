import { UNCLASSIFIED_EXPANSION } from '../utils/expansions';
import { useTranslate } from './useTranslate';

/**
 * The expansions keep their English name in both languages, the unclassified group is translated.
 */
export function useExpansionName() {
    const t = useTranslate();

    return ({ id, name }) => (id === UNCLASSIFIED_EXPANSION ? t('sheet.collections.uncategorized_category') : name);
}
