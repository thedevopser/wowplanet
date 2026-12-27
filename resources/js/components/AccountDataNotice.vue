<template>
    <div role="region" :aria-label="$t('auth.notice.label')" class="border-b border-default bg-surface-raised">
        <div class="mx-auto flex max-w-7xl flex-col gap-x-4 gap-y-1 px-4 py-2 sm:flex-row sm:items-center md:px-6">
            <div class="flex min-w-0 flex-1 items-center gap-3">
                <Icon :icon="RefreshCw" size="sm" class="shrink-0 text-info" />
                <p class="text-sm text-default">{{ message }}</p>
            </div>
            <div class="flex items-center justify-between gap-2">
                <Button variant="secondary" size="sm" :href="refreshUrl" external>{{ $t('auth.notice.refresh') }}</Button>
                <IconButton :icon="X" :label="$t('auth.notice.dismiss')" :title="$t('auth.notice.dismiss')" @click="emit('dismiss')" />
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import { RefreshCw, X } from 'lucide-vue-next';
import { useLocaleFormat } from '../composables/useLocaleFormat';
import { useTranslate } from '../composables/useTranslate';
import Button from './ui/Button.vue';
import Icon from './ui/Icon.vue';
import IconButton from './ui/IconButton.vue';

// The days of the site are those of Paris, and the server renders the same date as the browser.
const DATE_FORMAT = Object.freeze({ day: 'numeric', month: 'long', timeZone: 'Europe/Paris' });

const props = defineProps({
    // ISO 8601, null when the account was never read.
    accountDataAt: { type: String, default: null },
    refreshUrl: { type: String, required: true },
});

const emit = defineEmits(['dismiss']);

const t = useTranslate();
const { formatDate } = useLocaleFormat();

const message = computed(() => (props.accountDataAt === null
    ? t('auth.notice.stale_undated')
    : t('auth.notice.stale', { date: formatDate(props.accountDataAt, DATE_FORMAT) })));
</script>
