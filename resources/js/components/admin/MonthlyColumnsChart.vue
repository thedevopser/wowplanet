<template>
    <div>
        <div class="-mx-2 pl-6 sm:mx-0 sm:pl-8 sm:pr-40">
            <svg role="img" :aria-label="description" width="100%" :height="CHART_HEIGHT" class="block overflow-visible">
                <defs>
                    <pattern :id="hatchId" width="6" height="6" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
                        <rect width="6" height="6" fill="var(--wp-accent)" fill-opacity="0.4" />
                        <rect width="2.5" height="6" fill="var(--wp-accent)" />
                    </pattern>
                </defs>

                <g v-for="tick in scale.ticks" :key="tick">
                    <line x1="0" x2="100%" :y1="heightOf(tick)" :y2="heightOf(tick)" stroke="var(--wp-border)" />
                    <text data-tick x="0" dx="-6" dy="4" :y="heightOf(tick)" text-anchor="end" fill="var(--wp-text-subtle)" class="text-xs tabular-nums">{{ formatNumber(tick) }}</text>
                </g>

                <g v-for="milestone in visibleMilestones" :key="milestone.label" data-milestone>
                    <line :x1="percent(milestone.position)" :x2="percent(milestone.position)" :y1="PLOT_TOP" :y2="PLOT_BOTTOM" stroke="var(--wp-border-strong)" />
                    <text
                        v-if="!crowded"
                        data-milestone-label
                        :x="percent(milestone.position)"
                        :dx="milestone.onTheLeft ? 4 : -4"
                        :y="MILESTONE_LABEL_Y"
                        :text-anchor="milestone.onTheLeft ? 'start' : 'end'"
                        fill="var(--wp-text-muted)"
                        font-size="11"
                        class="max-sm:hidden"
                    >{{ $t(milestone.label) }}</text>
                </g>

                <g v-for="slot in slots" :key="slot.month" :data-month="slot.month">
                    <rect
                        v-if="slot.measured"
                        data-column
                        :x="percent(slot.position + COLUMN_MARGIN)"
                        :y="slot.top"
                        :width="percent(1 - 2 * COLUMN_MARGIN)"
                        :height="PLOT_BOTTOM - slot.top"
                        :fill="slot.current ? `url(#${hatchId})` : 'var(--wp-accent)'"
                    />
                    <text data-month-label :x="slot.center" :y="MONTH_Y" text-anchor="middle" fill="var(--wp-text-muted)" font-size="11">{{ slot.name }}</text>
                    <text v-if="slot.year" data-year :x="slot.center" :y="YEAR_Y" :text-anchor="slot.yearAnchor" fill="var(--wp-text-muted)" font-size="11" class="tabular-nums">{{ slot.year }}</text>
                    <text v-if="slot.current" data-running x="100%" :y="slot.closeToYear ? BELOW_YEAR_Y : YEAR_Y" text-anchor="end" fill="var(--wp-text-muted)" font-size="11">{{ $t('admin.returns.current_month') }}</text>
                </g>

                <g v-for="line in lines" :key="line.key" data-line>
                    <line x1="0" x2="100%" :y1="line.height" :y2="line.height" stroke="var(--wp-text-muted)" :stroke-dasharray="line.dashes" />
                    <text data-line-label x="100%" dx="8" dy="4" :y="line.labelHeight" fill="var(--wp-text-muted)" class="text-xs tabular-nums max-sm:hidden">{{ line.label }}</text>
                </g>

                <text
                    v-for="line in lines"
                    :key="line.key"
                    data-line-caption
                    x="0"
                    dx="4"
                    dy="-4"
                    :y="line.labelHeight"
                    fill="var(--wp-text-muted)"
                    v-bind="HALO"
                    class="text-xs tabular-nums sm:hidden"
                >{{ line.caption }}</text>

                <template v-for="slot in slots" :key="slot.month">
                    <text
                        v-if="slot.measured"
                        data-value
                        :x="slot.center"
                        :y="slot.top - 6"
                        text-anchor="middle"
                        fill="var(--wp-text)"
                        v-bind="HALO"
                        class="text-xs font-semibold tabular-nums sm:text-sm"
                    >{{ formatNumber(slot.value) }}</text>
                </template>
            </svg>
        </div>

        <ul v-if="visibleMilestones.length > 0" data-milestone-legend class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted" :class="{ 'sm:hidden': !crowded }">
            <li v-for="milestone in visibleMilestones" :key="milestone.label">│ {{ $t(milestone.label) }}, {{ formatMonth(milestone.month) }}</li>
        </ul>
    </div>
</template>

<script setup>
import { computed, useId } from 'vue';
import { useLocaleFormat } from '../../composables/useLocaleFormat';
import { useTranslate } from '../../composables/useTranslate';
import { areCrowded, columnScale, spreadLabels } from '../../utils/monthlyColumns';

const PLOT_TOP = 20;
const PLOT_BOTTOM = 220;
const CHART_HEIGHT = 268;
const MILESTONE_LABEL_Y = 12;
const MONTH_Y = 236;
const YEAR_Y = 250;
const BELOW_YEAR_Y = 264;
const COLUMN_MARGIN = 0.2;
const ZERO_STUB = 2;
const LABEL_GAP = 14;
const MONTHS_UNDER_RUNNING_LABEL = 3;
const THRESHOLD_DASHES = '6 4';
const BASELINE_DASHES = '2 3';

// Keeps a text readable where it crosses a line or a column.
const HALO = Object.freeze({ stroke: 'var(--wp-surface)', 'stroke-width': 3, 'paint-order': 'stroke' });

const props = defineProps({
    title: { type: String, required: true },
    months: { type: Array, required: true },
    thresholds: { type: Object, required: true },
    baseline: { type: Object, default: null },
    milestones: { type: Array, required: true },
});

const { formatNumber, formatDay, formatMonth } = useLocaleFormat();
const translate = useTranslate();
const hatchId = useId();

const scale = computed(() => columnScale(props.months.map((entry) => entry.value), props.thresholds.good));

// Horizontal positions are percentages: the chart follows its card, its texts keep their size.
const percent = (positionInMonths) => `${(positionInMonths / props.months.length) * 100}%`;
const heightOf = (value) => PLOT_BOTTOM - (value / scale.value.max) * (PLOT_BOTTOM - PLOT_TOP);

const startsYear = (position) => position === 0 || props.months[position]?.month.endsWith('-01');

function yearAnchor(position) {
    if (position > 1 || !startsYear(1)) {
        return 'middle';
    }

    return position === 0 ? 'end' : 'start';
}

// The running label ends with the chart and runs under the months before it.
const isCloseToYear = (position) => props.months.some((_, index) => startsYear(index) && index <= position && position - index < MONTHS_UNDER_RUNNING_LABEL);

const slots = computed(() => {
    const names = translate('admin.returns.months').split(' ');

    return props.months.map(({ month, status, value }, position) => {
        const [year, number] = month.split('-');

        return {
            month,
            position,
            value,
            name: names[Number(number) - 1],
            year: startsYear(position) ? year : null,
            yearAnchor: yearAnchor(position),
            closeToYear: isCloseToYear(position),
            center: percent(position + 0.5),
            top: Math.min(heightOf(value ?? 0), PLOT_BOTTOM - ZERO_STUB),
            measured: status !== 'unmeasured',
            current: status === 'current',
        };
    });
});

const thresholdLine = (key, value) => {
    const label = translate(`admin.returns.threshold.${key}`, { count: value });

    return { key, value, dashes: THRESHOLD_DASHES, label, caption: label };
};

const baselineLine = ({ value, on }) => ({
    key: 'baseline',
    value,
    dashes: BASELINE_DASHES,
    label: translate('admin.returns.baseline', { count: value, date: formatDay(on) }),
    caption: translate('admin.returns.baseline_short', { count: value }),
});

const lines = computed(() => {
    const drawn = [
        thresholdLine('passable', props.thresholds.passable),
        thresholdLine('good', props.thresholds.good),
        ...(props.baseline ? [baselineLine(props.baseline)] : []),
    ].map((line) => ({ ...line, height: heightOf(line.value) }));
    const labelHeights = spreadLabels(drawn.map((line) => line.height), LABEL_GAP);

    return drawn.map((line, index) => ({ ...line, labelHeight: labelHeights[index] }));
});

const visibleMilestones = computed(() => props.milestones
    .map((milestone) => ({ ...milestone, position: props.months.findIndex((entry) => entry.month === milestone.month) }))
    .filter((milestone) => milestone.position >= 0)
    .toSorted((first, second) => first.position - second.position)
    .map((milestone) => ({ ...milestone, onTheLeft: milestone.position < props.months.length / 2 })));

const crowded = computed(() => areCrowded(visibleMilestones.value.map((milestone) => milestone.position)));

const description = computed(() => {
    const complete = props.months.findLast((entry) => entry.status === 'complete');
    const described = complete ?? props.months.at(-1);
    const key = complete ? 'admin.returns.chart.label' : 'admin.returns.chart.label_current';
    const summary = translate(key, { title: props.title, month: formatMonth(described.month), value: formatNumber(described.value) });

    if (visibleMilestones.value.length === 0) {
        return summary;
    }

    const list = visibleMilestones.value
        .map((milestone) => translate('admin.returns.chart.milestone', { label: translate(milestone.label), month: formatMonth(milestone.month) }))
        .join(', ');

    return `${summary} ${translate('admin.returns.chart.milestones', { list })}`;
});
</script>
