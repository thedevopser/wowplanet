<template>
    <section :data-objective="objective.key" :aria-labelledby="titleId" class="rounded-ui-md border border-default bg-surface p-4 sm:p-5">
        <h2 :id="titleId" class="font-display text-xl font-semibold text-default">{{ $t(`admin.returns.${objective.key}.title`) }}</h2>
        <p class="mt-1 text-sm text-muted">{{ $t(`admin.returns.${objective.key}.help`) }}</p>
        <p v-if="hasNoLogin" class="mt-1 text-sm text-muted">{{ $t('admin.returns.okr3.none') }}</p>

        <ul data-role="thresholds" class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm tabular-nums text-muted">
            <li>{{ $t('admin.returns.threshold.passable', { count: objective.thresholds.passable }) }}</li>
            <li>{{ $t('admin.returns.threshold.good', { count: objective.thresholds.good }) }}</li>
            <li v-if="objective.baseline">{{ $t('admin.returns.baseline', { count: objective.baseline.value, date: formatDay(objective.baseline.on) }) }}</li>
        </ul>
        <p v-if="hasUnmeasuredMonth" class="mt-1 text-sm text-muted">{{ $t('admin.returns.since', { month: formatMonth(measuredSince) }) }}</p>

        <MonthlyColumnsChart
            class="mt-4"
            :title="$t(`admin.returns.${objective.key}.title`)"
            :months="objective.months"
            :thresholds="objective.thresholds"
            :baseline="objective.baseline"
            :milestones="milestones"
        />

        <Button
            variant="ghost"
            size="sm"
            class="mt-3 -ml-3"
            :aria-expanded="String(expanded)"
            :aria-controls="valuesId"
            :aria-describedby="titleId"
            @click="expanded = !expanded"
        >
            <Icon :icon="expanded ? ChevronUp : ChevronDown" size="sm" />
            {{ $t('admin.returns.show_values') }}
        </Button>

        <div :id="valuesId">
            <table v-if="expanded" class="mt-2 w-full text-sm" :aria-labelledby="titleId">
                <thead>
                    <tr class="border-b border-default text-left text-muted">
                        <th scope="col" class="py-2 pr-4 font-medium">{{ $t('admin.returns.column.month') }}</th>
                        <th scope="col" class="py-2 pr-4 font-medium">{{ $t('admin.returns.column.value') }}</th>
                        <th scope="col" class="py-2 font-medium">{{ $t('admin.returns.column.reached') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <template v-for="entry in measuredMonths" :key="entry.month">
                        <tr class="border-t border-default align-top">
                            <th scope="row" class="py-2 pr-4 text-left font-normal text-default">
                                {{ formatMonth(entry.month) }}<template v-if="entry.status === 'current'"> ({{ $t('admin.returns.current_month') }})</template>
                            </th>
                            <td class="py-2 pr-4 tabular-nums text-default">
                                {{ `${formatNumber(entry.value)} ` }}<small v-if="entry.partialWindow" class="whitespace-nowrap text-sm text-muted">({{ $t('admin.returns.okr2.underestimated') }})</small>
                            </td>
                            <td class="whitespace-nowrap py-2 text-default">{{ $t(`admin.returns.reached.${entry.reached}`) }}</td>
                        </tr>
                        <tr v-for="milestone in milestonesOf(entry.month)" :key="milestone.label">
                            <td colspan="3" class="pb-2 text-muted">{{ $t('admin.returns.milestone.row', { label: $t(milestone.label) }) }}</td>
                        </tr>
                    </template>
                </tbody>
            </table>
            <p v-if="expanded && hasPartialWindow" data-role="partial-window" class="mt-2 text-sm text-muted">{{ $t('admin.returns.okr2.partial_window') }}</p>
        </div>
    </section>
</template>

<script setup>
import { computed, ref, useId } from 'vue';
import { ChevronDown, ChevronUp } from 'lucide-vue-next';
import Button from '../ui/Button.vue';
import Icon from '../ui/Icon.vue';
import MonthlyColumnsChart from './MonthlyColumnsChart.vue';
import { useLocaleFormat } from '../../composables/useLocaleFormat';

const props = defineProps({
    objective: { type: Object, required: true },
    measuredSince: { type: String, required: true },
    milestones: { type: Array, required: true },
});

const { formatNumber, formatDay, formatMonth } = useLocaleFormat();

const titleId = useId();
const valuesId = useId();
const expanded = ref(false);

const measuredMonths = computed(() => props.objective.months.filter((entry) => entry.status !== 'unmeasured'));
const hasUnmeasuredMonth = computed(() => measuredMonths.value.length < props.objective.months.length);
const hasPartialWindow = computed(() => measuredMonths.value.some((entry) => entry.partialWindow));
const hasNoLogin = computed(() => props.objective.key === 'okr3' && measuredMonths.value.every((entry) => entry.value === 0));

const milestonesOf = (month) => props.milestones.filter((milestone) => milestone.month === month);
</script>
