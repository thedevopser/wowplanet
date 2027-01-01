<template>
    <Card as="section" class="space-y-4 p-4 sm:p-6">
        <div>
            <h2 id="disagreements-list" class="font-display text-2xl font-semibold text-default">Deux dates différentes</h2>
            <p class="mt-1 max-w-prose text-sm text-muted">
                Blizzard et AllTheThings (ATT) ne donnent pas la même extension. Blizzard l’emporte ; une recette reste à son palier.
            </p>
        </div>

        <ExpansionReportTypeChips with-all :type="disagreements.type" :hints="hints" @choose="emit('filter', { type: $event })" />

        <p role="status" class="text-sm tabular-nums text-muted">{{ countLabel(disagreements) }}</p>

        <EmptyState v-if="disagreements.items.length === 0" title="Aucun élément" />
        <ExpansionReportList v-else :items="disagreements.items" :columns="COLUMNS" labelledby="disagreements-list" :busy="busy">
            <template #blizzard="{ item }">
                <ExpansionName :expansion="item.blizzard" :names="expansionNames" />
                <span class="block text-xs text-subtle">{{ blizzardProof(item) }}</span>
            </template>
            <template #att="{ item }">
                <ExpansionName :expansion="item.att" :names="expansionNames" />
                <span class="block text-xs text-subtle">{{ attProof(item) }}</span>
            </template>
            <template #proposed="{ item }"><ExpansionName :expansion="item.proposed" :names="expansionNames" /></template>
        </ExpansionReportList>

        <Pagination
            :page="disagreements.page"
            :page-count="disagreements.pageCount"
            label="Pages des désaccords"
            @update:page="emit('filter', { type: disagreements.type, page: $event })"
        />
    </Card>
</template>

<script setup>
import { computed } from 'vue';
import Card from '../ui/Card.vue';
import EmptyState from '../ui/EmptyState.vue';
import Pagination from '../ui/Pagination.vue';
import ExpansionName from './ExpansionName.vue';
import ExpansionReportList from './ExpansionReportList.vue';
import ExpansionReportTypeChips from './ExpansionReportTypeChips.vue';
import { attProof, blizzardProof, countLabel } from '../../utils/expansionReport';

const COLUMNS = Object.freeze([
    { key: 'blizzard', label: 'D’après Blizzard' },
    { key: 'att', label: 'D’après ATT' },
    { key: 'proposed', label: 'Proposée', class: 'font-semibold' },
]);

const props = defineProps({
    disagreements: { type: Object, required: true },
    expansionNames: { type: Object, required: true },
    busy: { type: Boolean, default: false },
});

const emit = defineEmits(['filter']);

const hints = computed(() => {
    const counts = Object.entries(props.disagreements.counts);
    const all = counts.reduce((sum, [, count]) => sum + count, 0);

    return Object.fromEntries([['all', all], ...counts].map(([type, count]) => [type, count.toLocaleString('fr-FR')]));
});
</script>
