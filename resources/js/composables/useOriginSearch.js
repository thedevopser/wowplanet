import { onMounted, ref, watch } from 'vue';
import axios from 'axios';
import { isSearchable } from '../utils/expansionOrigin';

/**
 * Reads the results of the search the address describes, each time it changes. The last answer
 * stays in `results` while the next one is awaited.
 */
export function useOriginSearch(address) {
    const results = ref(null);
    const busy = ref(isSearchable(address().search));
    const failed = ref(false);

    let lastRequest = 0;

    function settle(answer, hasFailed) {
        results.value = answer;
        failed.value = hasFailed;
        busy.value = false;
    }

    async function load() {
        const request = ++lastRequest;
        const { search, type, page } = address();

        if (!isSearchable(search)) {
            settle(null, false);

            return;
        }

        failed.value = false;
        busy.value = true;

        const answer = await axios.get('/api/admin/expansion-origins', { params: { search, type, page } }).catch(() => null);

        // A later search has overtaken this one.
        if (request !== lastRequest) {
            return;
        }

        settle(answer?.data ?? null, answer === null);
    }

    onMounted(load);
    watch(address, load);

    return { results, busy, failed, load };
}
