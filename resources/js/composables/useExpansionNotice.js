import { computed, onMounted, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';

const COOKIE = 'wowplanet-expansion-notice';
const COOKIE_MAX_AGE = 60 * 60 * 24 * 30;

const readCookie = () => document.cookie.match(new RegExp(`(?:^|; )${COOKIE}=([^;]*)`))?.[1] ?? null;

function writeCookie(id) {
    const secure = window.location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = `${COOKIE}=${id}; path=/; max-age=${COOKIE_MAX_AGE}; SameSite=Lax${secure}`;
}

/**
 * Whether the page announces the last reclassification, and how to dismiss it. The server reads
 * the cookie in clear and no longer renders the notice.
 */
export function useExpansionNotice() {
    const page = usePage();
    const dismissedId = ref(null);
    const noticeId = computed(() => page.props.expansionNotice?.id ?? null);

    // A page taken back from the history still carries the notice dismissed since.
    onMounted(() => {
        dismissedId.value = readCookie();
    });

    return {
        visible: computed(() => noticeId.value !== null && String(noticeId.value) !== dismissedId.value),
        dismiss: () => {
            dismissedId.value = String(noticeId.value);
            writeCookie(noticeId.value);
        },
    };
}
