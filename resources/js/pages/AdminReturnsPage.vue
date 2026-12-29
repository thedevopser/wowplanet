<template>
    <div class="space-y-6">
        <Head>
            <title>{{ $t('admin.returns.title') }} - Administration WowPlanet</title>
        </Head>

        <AdminPageHeader :title="$t('admin.returns.title')" :description="$t('admin.returns.context')" />

        <EmptyState
            v-if="returns.state === 'empty'"
            :icon="ChartColumn"
            :title="$t('admin.returns.empty.title')"
            :message="$t('admin.returns.empty.message')"
        />

        <ErrorState v-else-if="returns.state === 'unavailable'" :message="$t('admin.returns.error')" @retry="router.reload()" />

        <template v-else>
            <div v-if="tiles.length > 0" data-role="tiles" class="grid gap-3 sm:grid-cols-3">
                <StatTile
                    v-for="objective in tiles"
                    :key="objective.key"
                    data-tile
                    :label="$t(`admin.returns.${objective.key}.title`)"
                    :value="formatNumber(objective.lastComplete.value)"
                    :delta="objective.lastComplete.delta"
                    :note="$t('admin.returns.last_month', { month: formatMonth(returns.lastCompleteMonth) })"
                />
            </div>

            <ReturnsObjectiveCard
                v-for="objective in returns.objectives"
                :key="objective.key"
                :objective="objective"
                :measured-since="returns.measuredSince"
                :milestones="returns.milestones"
            />
        </template>
    </div>
</template>

<script>
import AppLayout from '../layouts/AppLayout.vue';
import AdminLayout from '../layouts/AdminLayout.vue';

export default {
    layout: [AppLayout, AdminLayout],
};
</script>

<script setup>
import { computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { ChartColumn } from 'lucide-vue-next';
import AdminPageHeader from '../components/admin/AdminPageHeader.vue';
import ReturnsObjectiveCard from '../components/admin/ReturnsObjectiveCard.vue';
import EmptyState from '../components/ui/EmptyState.vue';
import ErrorState from '../components/ui/ErrorState.vue';
import StatTile from '../components/ui/StatTile.vue';
import { useLocaleFormat } from '../composables/useLocaleFormat';

const props = defineProps({
    returns: { type: Object, required: true },
});

const { formatNumber, formatMonth } = useLocaleFormat();

const tiles = computed(() => (props.returns.objectives ?? []).filter((objective) => objective.lastComplete !== null));
</script>
