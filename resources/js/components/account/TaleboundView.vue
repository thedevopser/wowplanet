<template>
    <div class="space-y-6">
        <CardGridSkeleton v-if="status === 'loading'" :label="$t('account.talebound.loading')" :count="5" />

        <ErrorState v-else-if="status === 'error'" :title="$t('account.talebound.error_title')" :message="errorMessage" @retry="start" />

        <EmptyState
            v-else-if="catalogueIsEmpty"
            :icon="BookOpen"
            :title="$t('account.talebound.empty.title')"
            :message="$t('account.talebound.empty.message')"
        />

        <template v-else>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <p class="text-sm text-muted">{{ $t('account.talebound.intro') }}</p>
                <div class="flex flex-wrap items-center gap-3">
                    <p v-if="updatedAt" class="text-xs text-subtle">{{ $t('account.updated_at', { date: updatedAt }) }}</p>
                    <Button data-refresh variant="secondary" :disabled="refreshing" @click="refresh">
                        <Icon :icon="RotateCw" size="sm" :class="{ 'motion-safe:animate-spin': refreshing }" />
                        {{ $t('account.update') }}
                    </Button>
                </div>
            </div>

            <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                <Card v-for="block in blocks" :key="block.key" as="li" :data-summary="block.key" class="space-y-2 p-4">
                    <p class="text-sm font-medium text-muted">{{ block.label }}</p>
                    <template v-if="block.available">
                        <p class="text-2xl font-bold tabular-nums text-default">{{ formatNumber(block.owned) }} / {{ formatNumber(block.total) }}</p>
                        <ProgressBar
                            :value="block.owned"
                            :max="Math.max(block.total, 1)"
                            :color="block.color"
                            :aria-label="$t('common.progress_of', { label: block.label, completed: block.owned, total: block.total })"
                        />
                    </template>
                    <p v-else class="text-sm text-subtle">{{ $t('account.talebound.unavailable_short') }}</p>
                </Card>
            </ul>

            <section v-for="block in listedBlocks" :key="block.key" :data-kind="block.key" class="space-y-3">
                <SectionHeader :level="2" :title="block.label" :description="block.available ? `${formatNumber(block.owned)} / ${formatNumber(block.total)}` : ''" />
                <p v-if="!block.available" data-unavailable class="text-sm text-muted">{{ $t(unavailableMessage(block)) }}</p>
                <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <Card v-for="entry in pageOf(block)" :key="entry.id" as="li" class="relative flex items-center gap-3 p-3">
                        <CollectionIcon :src="entry.icon_url" alt="" :fallback="block.label.charAt(0)" size="lg" />
                        <a
                            :href="wowheadLink(entry.path, locale)"
                            target="_blank"
                            rel="noopener"
                            class="min-w-0 flex-1 truncate text-sm font-semibold after:absolute after:inset-0 hover:underline"
                            :class="entry.is_completed ? 'text-default' : 'text-muted'"
                        >{{ entry.name }}</a>
                        <CompletionMark v-if="entry.is_completed !== null" :done="entry.is_completed" />
                    </Card>
                </ul>
                <Pagination
                    :page="pages[block.key] ?? 1"
                    :page-count="pageCountOf(block)"
                    :label="$t('account.talebound.pages', { title: block.label })"
                    @update:page="(page) => (pages[block.key] = page)"
                />
            </section>

            <p data-limits class="text-xs text-subtle">{{ $t('account.talebound.limits') }}</p>
        </template>
    </div>
</template>

<script setup>
import { computed, reactive } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { BookOpen, RotateCw } from 'lucide-vue-next';
import { useAccountComputation } from '../../composables/useAccountComputation';
import { useLocaleFormat } from '../../composables/useLocaleFormat';
import { useTranslate } from '../../composables/useTranslate';
import { useWowColor } from '../../composables/useWowColor';
import { hasExpiredAccess } from '../../utils/auth';
import { useWowheadTooltips } from '../../composables/useWowheadTooltips';
import { dimensionColor } from '../../utils/wowColors';
import { wowheadLink, wowheadSearch } from '../../utils/wowhead';
import CardGridSkeleton from '../CardGridSkeleton.vue';
import CollectionIcon from '../CollectionIcon.vue';
import CompletionMark from '../sheet/CompletionMark.vue';
import Button from '../ui/Button.vue';
import Card from '../ui/Card.vue';
import EmptyState from '../ui/EmptyState.vue';
import ErrorState from '../ui/ErrorState.vue';
import Icon from '../ui/Icon.vue';
import Pagination from '../ui/Pagination.vue';
import ProgressBar from '../ui/ProgressBar.vue';
import SectionHeader from '../ui/SectionHeader.vue';

const ACHIEVEMENTS = 'achievements';

const PER_PAGE = 12;

// The colour of the score dimension each kind reads as; toys have none of their own.
const KIND_DIMENSIONS = Object.freeze({ mount: 'mounts', pet: 'pets', toy: 'transmog', title: 'achievements', [ACHIEVEMENTS]: 'achievements' });

const EMPTY = Object.freeze({ talebound: { kinds: [], achievements: { available: true, completed: 0, total: 0, items: [] } }, updatedAt: null });

useWowheadTooltips();
const t = useTranslate();
const { formatNumber, formatDate, compareNames, locale } = useLocaleFormat();
const { safe } = useWowColor();

const { status, data, errorMessage, refreshing, start, refresh } = useAccountComputation({
    endpoint: '/api/account/talebound',
    refreshEndpoint: '/api/account/talebound/refresh',
    messages: { failed: t('account.talebound.not_loaded'), unavailable: t('account.talebound.not_loaded') },
});

const progress = computed(() => data.value ?? EMPTY);

// Only the collections of the account need the player's own token: asking Blizzard again
// gives nothing until it is refreshed.
const TOKEN_KINDS = new Set(['mount', 'pet', 'toy']);

const page = usePage();

function unavailableMessage(block) {
    const needsRefresh = TOKEN_KINDS.has(block.key) && hasExpiredAccess(page.props.auth);

    return needsRefresh ? 'account.talebound.unavailable_expired' : 'account.talebound.unavailable';
}

// Missing first, then by name: what is left to get comes before what is already owned.
const byMissingThenName = (first, second) => Number(first.is_completed === true) - Number(second.is_completed === true) || compareNames(first.name, second.name);

const withPath = (entry, path) => ({ ...entry, path: path ?? wowheadSearch(entry.name) });

const blocks = computed(() => {
    const { kinds, achievements } = progress.value.talebound;

    return [
        ...kinds.map((kind) => ({
            key: kind.kind,
            label: t(`account.talebound.kind.${kind.kind}`),
            available: kind.available,
            owned: kind.owned,
            total: kind.total,
            items: kind.items.map((entry) => withPath(entry, entry.wowhead)).toSorted(byMissingThenName),
        })),
        {
            key: ACHIEVEMENTS,
            label: t('account.talebound.kind.achievements'),
            available: achievements.available,
            owned: achievements.completed,
            total: achievements.total,
            items: achievements.items.map((entry) => withPath(entry, `achievement=${entry.id}`)).toSorted(byMissingThenName),
        },
    ].map((block) => ({ ...block, color: safe(dimensionColor, KIND_DIMENSIONS[block.key])?.base }));
});

const pages = reactive({});

const pageCountOf = (block) => Math.ceil(block.items.length / PER_PAGE);

function pageOf(block) {
    const start = ((pages[block.key] ?? 1) - 1) * PER_PAGE;

    return block.items.slice(start, start + PER_PAGE);
}

const listedBlocks = computed(() => blocks.value.filter((block) => block.total > 0));

const catalogueIsEmpty = computed(() => status.value === 'ready' && listedBlocks.value.length === 0);

const updatedAt = computed(() => {
    if (!progress.value.updatedAt) return '';

    return formatDate(progress.value.updatedAt, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
});
</script>
