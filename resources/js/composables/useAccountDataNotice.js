import { computed, onMounted, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { hasExpiredAccess, loginOrigin, loginUrl } from '../utils/auth';
import { useActiveLocale } from './useActiveLocale';

const DISMISSED_KEY = 'wowplanet-account-notice-dismissed';

const DISMISSED = '1';

// The pages that show the data of the account: the notice has nothing to say elsewhere.
const ACCOUNT_DATA_PAGES = new Set(['AccountPage']);

// A browser may refuse its storage: the notice then comes back on the next page load.
function readDismissed() {
    try {
        return sessionStorage.getItem(DISMISSED_KEY) === DISMISSED;
    } catch {
        return false;
    }
}

function writeDismissed() {
    try {
        sessionStorage.setItem(DISMISSED_KEY, DISMISSED);
    } catch {
        // Nothing to keep it in.
    }
}

/**
 * Whether the page must say that the account data is out of date, and where to refresh it.
 */
export function useAccountDataNotice() {
    const page = usePage();
    const locale = useActiveLocale();
    const dismissed = ref(false);

    // Read once mounted, so that the hydration starts from what the server rendered.
    onMounted(() => {
        dismissed.value = readDismissed();
    });

    return {
        visible: computed(() => !dismissed.value
            && hasExpiredAccess(page.props.auth)
            && ACCOUNT_DATA_PAGES.has(page.component)),
        accountDataAt: computed(() => page.props.auth?.accountDataAt ?? null),
        refreshUrl: computed(() => loginUrl(locale.value, {
            ...loginOrigin(page.component, page.url),
            trigger: 'refresh',
            remember: page.props.auth?.rememberedDevice === true,
        })),
        dismiss: () => {
            dismissed.value = true;
            writeDismissed();
        },
    };
}
