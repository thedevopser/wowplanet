<template>
    <div class="space-y-6">
        <Card v-if="changes.moves.length > 0" as="section" aria-labelledby="changes-moves" class="space-y-4 p-4 sm:p-6">
            <div>
                <h2 id="changes-moves" class="font-display text-2xl font-semibold text-default">Principaux déplacements</h2>
                <p class="mt-1 text-sm text-muted">Sélectionnez un déplacement pour n’afficher que lui dans la liste.</p>
            </div>
            <div role="group" aria-labelledby="changes-moves" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                <button
                    v-for="move in changes.moves"
                    :key="`${move.type}-${move.from}-${move.to}`"
                    type="button"
                    data-move
                    :aria-pressed="String(isChosen(move))"
                    class="min-h-11 rounded-ui-md border bg-surface-raised px-3 py-2.5 text-left text-sm text-default transition-colors duration-fast hover:border-strong
                        focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent"
                    :class="isChosen(move) ? 'border-accent ring-1 ring-accent' : 'border-default'"
                    @click="choose(move)"
                >
                    <span class="flex items-baseline justify-between gap-3">
                        <span>{{ elementType(move.type).label }} · {{ expansionLabel(move.from, expansionNames) }} → <strong class="font-semibold">{{ expansionLabel(move.to, expansionNames) }}</strong></span>
                        <strong class="font-semibold tabular-nums">{{ formatNumber(move.elements) }}</strong>
                    </span>
                    <span aria-hidden="true" class="mt-2 block h-1 overflow-hidden rounded-full bg-background">
                        <span class="block h-full rounded-full bg-accent" :style="{ width: `${(move.elements / changes.moves[0].elements) * 100}%` }" />
                    </span>
                </button>
            </div>
        </Card>

        <Card as="section" aria-labelledby="changes-list" class="space-y-4 p-4 sm:p-6">
            <h2 id="changes-list" class="font-display text-2xl font-semibold text-default">Éléments concernés</h2>

            <div class="flex flex-wrap gap-x-6 gap-y-3">
                <Select
                    label="Type"
                    :model-value="changes.type ?? ALL"
                    :options="TYPE_OPTIONS"
                    :disabled="isOffTier"
                    @update:model-value="filter({ type: orNothing($event) })"
                />
                <Select label="Nature" :model-value="changes.nature" :options="natureOptions" @update:model-value="filter({ nature: $event })" />
                <Select label="Extension actuelle" :model-value="changes.from ?? ALL" :options="fromOptions" @update:model-value="filter({ from: orNothing($event) })" />
                <Select label="Extension proposée" :model-value="changes.to ?? ALL" :options="toOptions" @update:model-value="filter({ to: orNothing($event) })" />
            </div>

            <p role="status" class="text-sm tabular-nums text-muted">{{ countLabel(changes) }}</p>

            <EmptyState v-if="missingTypes.includes(changes.type)" :title="MISSING_DATA" />

            <EmptyState v-else-if="changes.items.length === 0" title="Aucun élément">
                <template v-if="isFiltered" #action>
                    <Button data-action="clear-filters" @click="emit('filter', {})">Retirer les filtres</Button>
                </template>
            </EmptyState>

            <ExpansionReportList v-else :items="changes.items" :columns="columns" labelledby="changes-list" :busy="busy">
                <template #current="{ item }"><ExpansionName :expansion="item.current" :names="expansionNames" /></template>
                <template #proposed="{ item }"><ExpansionName :expansion="item.proposed" :names="expansionNames" /></template>
                <template #arrival="{ item }"><ExpansionName :expansion="item.arrival" :names="expansionNames" /></template>
                <template #origin="{ item }">{{ originLabel(item) }}</template>
            </ExpansionReportList>

            <Pagination :page="changes.page" :page-count="changes.pageCount" label="Pages des éléments concernés" @update:page="filter({ page: $event })" />
        </Card>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import Button from '../ui/Button.vue';
import Card from '../ui/Card.vue';
import EmptyState from '../ui/EmptyState.vue';
import Pagination from '../ui/Pagination.vue';
import Select from '../ui/Select.vue';
import ExpansionName from './ExpansionName.vue';
import ExpansionReportList from './ExpansionReportList.vue';
import { DEFAULT_NATURE, ELEMENT_TYPES, MISSING_DATA, OFF_TIER_NATURE, countLabel, elementType, expansionLabel, originLabel } from '../../utils/expansionReport';

// A select item cannot carry an empty value: "all of them" needs a value of its own.
const ALL = 'all';
const WITHOUT_EXPANSION = 'none';

const NATURES = Object.freeze([
    { value: 'moved', label: 'Déplacés' },
    { value: 'invalid', label: 'Invalides' },
    { value: 'unclassified', label: 'Non classés' },
    { value: OFF_TIER_NATURE, label: 'Recettes arrivées hors de leur palier' },
]);

const TYPE_OPTIONS = Object.freeze([{ value: ALL, label: 'Tous les types' }, ...ELEMENT_TYPES.map(({ value, label }) => ({ value, label }))]);

const props = defineProps({
    changes: { type: Object, required: true },
    expansionNames: { type: Object, required: true },
    // The types an older report was made without.
    missingTypes: { type: Array, default: () => [] },
    busy: { type: Boolean, default: false },
});

const emit = defineEmits(['filter']);

const formatNumber = (value) => value.toLocaleString('fr-FR');
const orNothing = (value) => (value === ALL ? null : value);
const labelOf = (value) => expansionLabel(value === WITHOUT_EXPANSION ? null : Number(value), props.expansionNames);
const optionsOf = (values) => [{ value: ALL, label: 'Toutes' }, ...values.map((value) => ({ value, label: labelOf(value) }))];

const natureOptions = computed(() => NATURES.map((nature) => ({ ...nature, hint: formatNumber(props.changes.natures[nature.value]) })));
const fromOptions = computed(() => optionsOf(props.changes.fromValues));
const toOptions = computed(() => optionsOf(props.changes.toValues));

const isOffTier = computed(() => props.changes.nature === OFF_TIER_NATURE);

const isFiltered = computed(() => props.changes.nature !== DEFAULT_NATURE || ['type', 'from', 'to'].some((name) => props.changes[name] !== null));

const columns = computed(() => [
    { key: 'current', label: 'Actuelle' },
    { key: 'proposed', label: 'Proposée', class: 'font-semibold' },
    ...(isOffTier.value ? [{ key: 'arrival', label: 'Arrivée dans le jeu' }] : []),
    { key: 'origin', label: 'Origine', class: 'text-muted' },
]);

// Any change of filter goes back to the first page; only turning the page names one.
// The nature of the recipes outside their tier implies their type: the address leaves it out,
// so that leaving this nature brings every type back.
const filter = (changed) => {
    const { nature, from, to } = props.changes;
    const next = { type: isOffTier.value ? null : props.changes.type, nature, from, to, ...changed };

    emit('filter', next.nature === OFF_TIER_NATURE ? { ...next, type: null } : next);
};

const targetOf = (move) => ({ type: move.type, from: String(move.from), to: String(move.to) });

const isChosen = (move) => props.changes.nature === DEFAULT_NATURE && Object.entries(targetOf(move)).every(([name, value]) => props.changes[name] === value);

const choose = (move) => emit('filter', isChosen(move) ? {} : targetOf(move));
</script>
