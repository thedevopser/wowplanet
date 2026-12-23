import { watch } from 'vue';

const TONE_BY_FLASH_KEY = Object.freeze({ success: 'success', error: 'error' });

function showFlash(flash, toasts) {
    for (const [key, tone] of Object.entries(TONE_BY_FLASH_KEY)) {
        const message = flash?.[key];
        if (typeof message === 'string' && message !== '') {
            toasts.show({ title: message, tone });
        }
    }
}

// A session flash lives for a single response: every visit brings a new flash object,
// so watching its identity shows each message once. The server writes its messages in the
// language of the page.
export function watchFlashMessages(page, toasts) {
    return watch(() => page.props.flash, (flash) => showFlash(flash, toasts), { immediate: true });
}
