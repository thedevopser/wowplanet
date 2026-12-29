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
                        <tr v-for="row in summary.types" :key="row.type" :data-type="row.type" class="border-b border-default text-right tabular-nums text-default last:border-0">
                            <th scope="row" class="py-2.5 pr-4 text-left font-medium">{{ TYPE_NAMES[row.type] }}</th>
                            <td v-for="column in COLUMNS" :key="column.key" class="py-2.5 pr-4 last:pr-0">
                                {{ formatNumber(row[column.key]) }}
                                <span v-if="column.key === 'unclassified'" class="text-subtle">({{ unclassifiedShare(row) }})</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </Card>

        <Card as="section" class="space-y-4 p-4 sm:p-6">
            <h2 id="summary-expansions" class="font-display text-2xl font-semibold text-default">Par extension, avant et après</h2>
            <div class="relative overflow-x-auto" tabindex="0" role="region" aria-labelledby="summary-expansions">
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
import Card from '../ui/Card.vue';
import ExpansionName from './ExpansionName.vue';
import { shareRoundedUp } from '../../utils/expansionReport';
import { formatSigned } from '../../utils/importHistory';

const TYPE_NAMES = Object.freeze({ quest: 'Quêtes' });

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
});

// The share counts every element proposed as unclassified, the invalid ones included: it is
// the figure the project is held to, unlike the count, which adds up with the other natures.
const unclassifiedShare = (row) => shareRoundedUp(row.proposedUnclassified, row.active);

const formatNumber = (value) => value.toLocaleString('fr-FR');

// One scale for the whole table: two rows compare by their bars too.
const largest = computed(() => Math.max(1, ...props.summary.expansions.flatMap((row) => [row.before, row.after])));

const barWidth = (elements) => `${(elements / largest.value) * 100}%`;
</script>
