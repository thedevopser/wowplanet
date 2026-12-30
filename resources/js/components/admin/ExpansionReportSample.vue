<template>
    <div>
        <Card as="section" class="space-y-4 p-4 sm:p-6">
            <div>
                <h2 id="sample-list" class="font-display text-2xl font-semibold text-default">{{ sample.items.length }} éléments à contrôler</h2>
                <p class="mt-1 max-w-prose text-sm text-muted">
                    Ouvrez la fiche Wowhead, comparez, notez. Au-delà de {{ ALLOWED_ERRORS }} erreurs, le verdict est l’arrêt.
                    <template v-if="sample.type === RECIPE">Pour une recette, contrôlez l’extension du palier de métier, pas la date d’ajout.</template>
                </p>
            </div>

            <ExpansionReportTypeChips :type="sample.type" :hints="progress" @choose="emit('choose-type', $event)" />

            <p v-if="!kept" role="alert" class="rounded-ui-md border border-warning bg-surface p-4 text-sm text-default">
                Ce navigateur ne garde pas vos réponses : copiez le bilan avant de quitter la page.
            </p>

            <EmptyState v-if="shown.length === 0" title="Aucun élément" />
            <!-- The margin keeps what takes the focus above the bar stuck to the bottom. -->
            <ExpansionReportList v-else :items="shown" :columns="COLUMNS" labelledby="sample-list" :busy="busy" class="[&_a]:scroll-mb-48 [&_button]:scroll-mb-48">
                <template #proposed="{ item }"><ExpansionName :expansion="item.proposed" :names="expansionNames" /></template>
                <template #origin="{ item }">{{ originLabel(item) }}</template>
                <template #judge="{ item }">
                    <div role="group" :aria-label="item.name" class="flex gap-2">
                        <Button
                            v-for="choice in CHOICES"
                            :key="choice.value"
                            :data-answer-as="choice.value"
                            :variant="isGiven(item, choice) ? choice.variant : 'secondary'"
                            :aria-pressed="String(isGiven(item, choice))"
                            class="flex-1 lg:flex-none"
                            @click="emit('answer', answerKey(item), choice.value)"
                        >
                            <Icon v-if="isGiven(item, choice)" :icon="choice.icon" size="sm" />
                            {{ choice.label }}
                        </Button>
                    </div>
                </template>
            </ExpansionReportList>
        </Card>

        <!-- The right padding leaves its place to the floating button of the tasks. -->
        <div
            data-role="verdict"
            class="sticky bottom-0 z-sticky mt-4 flex flex-wrap items-center justify-between gap-3 rounded-t-ui-md border border-strong bg-surface-raised p-4 pr-20 shadow-elevation-2"
        >
            <div role="status" class="text-sm tabular-nums text-default">
                <p><strong class="font-semibold">{{ checkedLabel(tally) }}</strong> · {{ answersLabel(tally) }}</p>
                <p class="font-semibold" :class="VERDICT_TONES[verdict.state]">{{ verdict.label }}</p>
            </div>
            <Button data-action="copy" @click="copy">Copier le bilan</Button>
        </div>

        <Dialog v-model:open="isCopyRefused" title="Bilan à copier" description="Le navigateur a refusé la copie : copiez ce texte vous-même." @open-auto-focus="selectReport">
            <textarea
                ref="field"
                readonly
                rows="10"
                aria-label="Bilan"
                class="w-full rounded-ui-md border border-strong bg-background p-3 font-mono text-xs text-default
                    focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent"
                :value="reportText"
            />
        </Dialog>
    </div>
</template>

<script setup>
import { computed, ref, useTemplateRef } from 'vue';
import { Check, X } from 'lucide-vue-next';
import Button from '../ui/Button.vue';
import Card from '../ui/Card.vue';
import Dialog from '../ui/Dialog.vue';
import EmptyState from '../ui/EmptyState.vue';
import Icon from '../ui/Icon.vue';
import ExpansionName from './ExpansionName.vue';
import ExpansionReportList from './ExpansionReportList.vue';
import ExpansionReportTypeChips from './ExpansionReportTypeChips.vue';
import { useToastStore } from '../../stores/toasts';
import { ELEMENT_TYPES, originLabel } from '../../utils/expansionReport';
import { ALLOWED_ERRORS, RIGHT, WRONG, answerKey, answersLabel, checkedLabel, sampleReport, sampleTally, sampleVerdict } from '../../utils/expansionSample';

const RECIPE = 'recipe';

const COLUMNS = Object.freeze([
    { key: 'proposed', label: 'Proposée', class: 'font-semibold' },
    { key: 'origin', label: 'Origine', class: 'text-muted' },
    { key: 'judge', label: 'Est-ce juste ?', wide: true },
]);

const CHOICES = Object.freeze([
    { value: RIGHT, label: 'Juste', icon: Check, variant: 'primary' },
    { value: WRONG, label: 'Faux', icon: X, variant: 'danger' },
]);

const VERDICT_TONES = Object.freeze({ stop: 'text-danger', held: 'text-success', pending: 'text-muted' });

const props = defineProps({
    sample: { type: Object, required: true },
    report: { type: Object, required: true },
    expansionNames: { type: Object, required: true },
    answers: { type: Object, required: true },
    // Whether the browser keeps the answers once the page is left.
    kept: { type: Boolean, default: true },
    busy: { type: Boolean, default: false },
});

const emit = defineEmits(['choose-type', 'answer']);

const toasts = useToastStore();
const field = useTemplateRef('field');
const isCopyRefused = ref(false);

const ofType = (type) => props.sample.items.filter((item) => item.type === type);

const shown = computed(() => ofType(props.sample.type));
const tally = computed(() => sampleTally(props.sample.items, props.answers));
const verdict = computed(() => sampleVerdict(tally.value));

const progress = computed(() => Object.fromEntries(ELEMENT_TYPES.map(({ value }) => {
    const { checked, total } = sampleTally(ofType(value), props.answers);

    return [value, `${checked}/${total}`];
})));

const reportText = computed(() => sampleReport({ report: props.report, items: props.sample.items, answers: props.answers, names: props.expansionNames }));

const isGiven = (item, choice) => props.answers[answerKey(item)] === choice.value;

async function copy() {
    try {
        await navigator.clipboard.writeText(reportText.value);
    } catch {
        isCopyRefused.value = true;

        return;
    }

    toasts.show({ title: 'Bilan copié', tone: 'success' });
}

function selectReport(event) {
    event.preventDefault();
    field.value.focus();
    field.value.select();
}
</script>
