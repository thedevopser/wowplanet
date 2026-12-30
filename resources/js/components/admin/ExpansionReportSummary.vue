<template>
    <div class="space-y-6">
        <Card as="section" class="space-y-4 p-4 sm:p-6">
            <h2 id="summary-types" class="font-display text-2xl font-semibold text-default">Par type</h2>
            <div class="relative overflow-x-auto" tabindex="0" role="region" aria-labelledby="summary-types">
                <table class="w-full whitespace-nowrap text-sm" aria-labelledby="summary-types">
                    <thead>
                        <tr class="border-b border-default text-right text-xs text-muted">
                            <th scope="col" class="py-2 pr-4 text-left font-medium">Type</th>
                            <th v-for="column in COLUMNS" :key="column.key" scope="col" class="py-2 pr-4 font-medium last:pr-0">{{ column.label }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in rows"
                            :key="row.value"
                            :data-type="row.value"
                            class="border-b border-default text-right tabular-nums text-default last:border-0"
                            :class="{ 'font-semibold': row.value === WHOLE }"
                        >
                            <th scope="row" class="py-2.5 pr-4 text-left" :class="row.value === WHOLE ? 'font-semibold' : 'font-medium'">{{ row.label }}</th>
                            <template v-if="row.figures">
                                <td v-for="column in COLUMNS" :key="column.key" class="py-2.5 pr-4 last:pr-0">
                                    {{ formatNumber(row.figures[column.key]) }}
                                    <span v-if="column.key === 'unclassified'" class="font-normal text-subtle">({{ unclassifiedShare(row.figures) }})</span>
                                </td>
                            </template>
                            <td v-else :colspan="COLUMNS.length" class="py-2.5 text-left text-muted">Absent de ce rapport</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Card>

        <Card as="section" class="space-y-4 p-4 sm:p-6">
            <h2 id="summary-expansions" class="font-display text-2xl font-semibold text-default">Par extension, avant et après</h2>
            <div role="group" aria-label="Type" class="flex flex-wrap gap-2">
                <Button
                    v-for="type in ELEMENT_TYPES"
                    :key="type.value"
                    :data-choose-type="type.value"
                    size="sm"
                    :variant="type.value === summary.type ? 'primary' : 'secondary'"
                    :aria-pressed="String(type.value === summary.type)"
                    @click="emit('choose-type', type.value)"
                >
                    {{ type.label }}
                </Button>
            </div>
            <EmptyState v-if="missingTypes.includes(summary.type)" :title="MISSING_DATA" />
            <div v-else class="relative overflow-x-auto" tabindex="0" role="region" aria-labelledby="summary-expansions">
                <table class="w-full whitespace-nowrap text-sm" aria-labelledby="summary-expansions">
                    <thead>
                        <tr class="border-b border-default text-right text-xs text-muted">
                            <th scope="col" class="py-2 pr-4 text-left font-medium">Extension</th>
                            <th scope="col" class="py-2 pr-4 font-medium">Avant</th>
                            <th scope="col" class="py-2 pr-4 font-medium">Après</th>
                            <th scope="col" class="py-2 pr-4 font-medium">Écart</th>
                            <td aria-hidden="true" class="w-2/5 min-w-40 py-2 text-left">
                                <span class="inline-flex items-center gap-4">
                                    <span class="inline-flex items-center gap-1.5"><span class="w-3 border-t-8 border-strong" />avant</span>
                                    <span class="inline-flex items-center gap-1.5"><span class="w-3 border-t-8 border-accent" />après</span>
                                </span>
                            </td>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in summary.expansions"
                            :key="String(row.expansion)"
                            :data-expansion="String(row.expansion)"
                            class="border-b border-default text-right tabular-nums text-default last:border-0"
                        >
                            <th scope="row" class="py-2.5 pr-4 text-left font-normal"><ExpansionName :expansion="row.expansion" :names="expansionNames" /></th>
                            <td class="py-2.5 pr-4">{{ formatNumber(row.before) }}</td>
                            <td class="py-2.5 pr-4">{{ formatNumber(row.after) }}</td>
                            <td class="py-2.5 pr-4">{{ formatSigned(row.after - row.before) }}</td>
                            <td aria-hidden="true" class="py-2.5">
                                <span class="grid gap-0.5">
                                    <span class="border-t-8 border-strong" :style="{ width: barWidth(row.before) }" />
                                    <span class="border-t-8 border-accent" :style="{ width: barWidth(row.after) }" />
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Card>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import Button from '../ui/Button.vue';
import Card from '../ui/Card.vue';
import EmptyState from '../ui/EmptyState.vue';
import ExpansionName from './ExpansionName.vue';
import { ELEMENT_TYPES, MISSING_DATA, shareRoundedUp } from '../../utils/expansionReport';
import { formatSigned } from '../../utils/importHistory';

const WHOLE = 'whole';

const COLUMNS = Object.freeze([
    { key: 'active', label: 'Actifs' },
    { key: 'unchanged', label: 'Inchangés' },
    { key: 'moved', label: 'Déplacés' },
    { key: 'firstDated', label: 'Datés pour la première fois' },
    { key: 'unclassified', label: 'Non classés' },
    { key: 'invalid', label: 'Invalides' },
]);

const props = defineProps({
    summary: { type: Object, required: true },
    expansionNames: { type: Object, required: true },
    // The types an older report was made without.
    missingTypes: { type: Array, default: () => [] },
});

const emit = defineEmits(['choose-type']);

const rows = computed(() => [
    ...ELEMENT_TYPES.map(({ value, label }) => ({ value, label, figures: props.summary.types.find(({ type }) => type === value) })),
    { value: WHOLE, label: 'Base entière', figures: props.summary.whole },
]);

// The share counts every element proposed as unclassified, the invalid ones included: it is
// the figure the project is held to, unlike the count, which adds up with the other natures.
const unclassifiedShare = (row) => shareRoundedUp(row.proposedUnclassified, row.active);

const formatNumber = (value) => value.toLocaleString('fr-FR');

// One scale for the whole table: two rows compare by their bars too.
const largest = computed(() => Math.max(1, ...props.summary.expansions.flatMap((row) => [row.before, row.after])));

const barWidth = (elements) => `${(elements / largest.value) * 100}%`;
</script>
