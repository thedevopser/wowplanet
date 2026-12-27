import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { loginOrigin, loginUrl } from '../utils/auth';
import { useActiveLocale } from './useActiveLocale';

/**
 * Where a player reads the account again on Battle.net, to come back to the current page. A
 * device already remembered stays so.
 */
export function useAccountRefreshUrl() {
    const page = usePage();
    const locale = useActiveLocale();

    return computed(() => loginUrl(locale.value, {
        ...loginOrigin(page.component, page.url),
        trigger: 'refresh',
        remember: page.props.auth?.rememberedDevice === true,
    }));
}
