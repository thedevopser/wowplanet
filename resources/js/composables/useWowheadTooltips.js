import { onMounted, onUpdated, nextTick } from 'vue';

// tooltips.js is deferred: a page can be shown, or a visit end, before it has run.
export function refreshWowheadLinks() {
    if (typeof window.$WowheadPower?.refreshLinks === 'function') {
        window.$WowheadPower.refreshLinks();
    }
}

export function useWowheadTooltips() {
    onMounted(() => nextTick(refreshWowheadLinks));
    onUpdated(() => nextTick(refreshWowheadLinks));

    return { refreshWowheadLinks };
}
