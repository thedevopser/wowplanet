<template>
    <p v-if="syncedAt" class="text-sm text-subtle">
        <time :datetime="syncedAt">{{ $t('database.synced_at', { date: formatDate(syncedAt, DATE_FORMAT) }) }}</time>
    </p>
</template>

<script setup>
import { useLocaleFormat } from '../composables/useLocaleFormat';

// The sitemap writes its lastmod in UTC: the same zone keeps the same calendar day, and the
// server render matches the hydration whatever the zone of the reader.
const DATE_FORMAT = Object.freeze({ day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });

defineProps({
    syncedAt: { type: String, default: null },
});

const { formatDate } = useLocaleFormat();
</script>
