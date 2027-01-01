<template>
    <Card as="section" class="space-y-4 p-4 sm:p-6">
        <div>
            <h2 ref="heading" tabindex="-1" class="font-display text-2xl font-semibold text-default focus:outline-none">Reclassement</h2>
            <p class="mt-1 max-w-prose text-sm text-muted">
                Donne à chaque quête, haut fait et recette actif l’extension que le rapport propose, et enregistre son origine. Seul le dernier reclassement s’annule.
            </p>
        </div>

        <div v-if="notices.length > 0" ref="messages" class="space-y-3">
            <div
                v-for="notice in notices"
                :id="noticeId(notice)"
                :key="notice.reason"
                role="alert"
                tabindex="-1"
                class="rounded-ui-md border bg-surface p-4 text-sm text-default focus:outline-none"
                :class="BORDERS[notice.tone]"
            >
                <p class="font-semibold">{{ notice.title }}</p>
                <p v-if="notice.detail" class="mt-1 text-muted">{{ notice.detail }}</p>
                <p v-if="notice.file" class="mt-1 break-all font-mono text-xs text-muted">{{ notice.file }}</p>
            </div>
        </div>

        <div v-if="staleReport" class="rounded-ui-md border border-info bg-surface p-4 text-sm text-default">
            <p class="font-semibold">{{ staleReport.title }}</p>
            <p class="mt-1 text-muted">{{ staleReport.detail }}</p>
        </div>

        <Button
            data-action="reclassify"
            class="w-full sm:w-auto"
            :variant="inForce ? 'secondary' : 'primary'"
            :disabled="refusal !== null"
            :aria-describedby="refusal ? noticeId(refusal) : undefined"
            @click="ask(APPLY)"
        >
            Appliquer le reclassement
        </Button>

        <div class="flex flex-col gap-4 border-t border-default pt-4 text-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h3 class="font-semibold text-default">Dernier reclassement</h3>
                <p v-for="line in latestLines" :key="line" class="mt-1 tabular-nums text-muted">{{ line }}</p>
            </div>
            <Button
                v-if="reclassification.canUndo"
                data-action="undo"
                variant="danger"
                class="w-full shrink-0 sm:w-auto"
                :disabled="reclassification.importRunning"
                :aria-describedby="reclassification.importRunning && refusal ? noticeId(refusal) : undefined"
                @click="ask(UNDO)"
            >
                Annuler ce reclassement
            </Button>
        </div>

        <Dialog
            :open="asked === APPLY"
            title="Appliquer le reclassement&nbsp;?"
            :description="basis"
            :busy="running"
            @update:open="asked = null"
            @open-auto-focus="focusRenounce"
        >
            <table v-if="!staleReport" class="w-full text-sm">
                <thead>
                    <tr class="border-b border-default text-right text-xs text-muted">
                        <th scope="col" class="py-2 pr-4 text-left font-medium">Type</th>
                        <th scope="col" class="py-2 pr-4 font-medium">Actifs</th>
                        <th scope="col" class="py-2 font-medium">Changent d’extension</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in rows" :key="row.value" class="border-b border-default text-right tabular-nums last:border-0">
                        <th scope="row" class="py-2.5 pr-4 text-left font-medium">{{ row.label }}</th>
                        <template v-if="row.figures">
                            <td class="py-2.5 pr-4">{{ formatNumber(row.figures.active) }}</td>
                            <td class="py-2.5">{{ formatNumber(row.figures.changed) }}</td>
                        </template>
                        <td v-else colspan="2" class="py-2.5 text-left text-muted">Absent de ce rapport</td>
                    </tr>
                </tbody>
            </table>
            <p class="text-sm text-muted" :class="{ 'mt-4': !staleReport }">{{ consequence }}</p>
            <template #footer>
                <Button data-renounce :disabled="running" @click="asked = null">Ne pas appliquer</Button>
                <Button variant="primary" :loading="running" @click="apply">Appliquer</Button>
            </template>
        </Dialog>

        <Dialog
            v-if="reclassification.latest"
            :open="asked === UNDO"
            :title="undoTitle"
            description="Chaque élément reclassé retrouve l’extension et l’origine qu’il avait avant. Les éléments arrivés depuis ne changent pas. Le bandeau est retiré du site."
            :busy="running"
            @update:open="asked = null"
            @open-auto-focus="focusRenounce"
        >
            <template #footer>
                <Button data-renounce :disabled="running" @click="asked = null">Garder le reclassement</Button>
                <Button variant="danger" :loading="running" @click="undo">Annuler le reclassement</Button>
            </template>
        </Dialog>
    </Card>
</template>

<script setup>
import { computed, nextTick, ref, useId, useTemplateRef, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import Button from '../ui/Button.vue';
import Card from '../ui/Card.vue';
import Dialog from '../ui/Dialog.vue';
import { useToastStore } from '../../stores/toasts';
import { ELEMENT_TYPES, producedAt } from '../../utils/expansionReport';
import { STALE_STATE, TOO_MANY_REQUESTS, failureNotice, isOutOfRequests, refusalNotice } from '../../utils/expansionReclassification';

const RECLASSIFIED_TYPES = ELEMENT_TYPES.filter(({ value }) => ['quest', 'achievement', 'recipe'].includes(value));

const APPLY = 'apply';
const UNDO = 'undo';

const ENDPOINT = '/api/admin/expansion-reclassifications';

const STALE_SINCE_RECLASSIFICATION = Object.freeze({
    title: 'Le rapport affiché date d’avant ce reclassement.',
    detail: 'Produisez-en un nouveau : il ne doit plus compter aucun écart sur les quêtes, les hauts faits et les recettes.',
    basis: 'Le rapport date d’avant le dernier reclassement : ses écarts ne valent plus.',
});

const STALE_SINCE_UNDO = Object.freeze({
    title: 'Le rapport affiché date d’avant l’annulation.',
    detail: 'Produisez-en un nouveau pour relire les écarts.',
    basis: 'Le rapport date d’avant l’annulation : ses écarts ne valent plus.',
});

const BORDERS = Object.freeze({ warning: 'border-warning', danger: 'border-danger' });

const props = defineProps({
    // What the server announces: the refusal to expect, the last reclassification, and whether the report still holds.
    reclassification: { type: Object, required: true },
    report: { type: Object, default: null },
    // The figures of the report, by type.
    types: { type: Array, default: () => [] },
});

const toasts = useToastStore();
const id = useId();
const heading = useTemplateRef('heading');
const messages = useTemplateRef('messages');

const asked = ref(null);
const running = ref(false);
const failure = ref(null);

const formatNumber = (value) => value.toLocaleString('fr-FR');
const updatedElements = (elements) => `${formatNumber(elements)} élément${elements > 1 ? 's' : ''} mis à jour`;
const restoredElements = (elements) => `${formatNumber(elements)} ${elements > 1 ? 'éléments rendus à leur' : 'élément rendu à son'} état d’avant`;
const noticeId = ({ reason }) => `${id}-${reason}`;

const inForce = computed(() => props.reclassification.latest !== null && props.reclassification.latest.undoneAt === null);

const consequence = computed(() => (inForce.value
    ? `Si des éléments changent, le reclassement du ${producedAt(props.reclassification.latest.createdAt)} ne pourra plus être annulé, et le bandeau repart pour 14 jours.`
    : 'Un bandeau annoncera le changement pendant 14 jours sur les pages publiques.'));

const staleReport = computed(() => {
    if (!props.reclassification.reportStale) {
        return null;
    }

    return inForce.value ? STALE_SINCE_RECLASSIFICATION : STALE_SINCE_UNDO;
});

const refusal = computed(() => (props.reclassification.refusal ? refusalNotice(props.reclassification.refusal) : null));

const notices = computed(() => [failure.value?.reason === refusal.value?.reason ? null : failure.value, refusal.value].filter(Boolean));

const latestLines = computed(() => {
    const { latest } = props.reclassification;

    if (latest === null) {
        return ['Aucun reclassement appliqué : rien à annuler.'];
    }

    const applied = `Appliqué le ${producedAt(latest.createdAt)} · ${updatedElements(latest.elements)}`;

    return latest.undoneAt === null ? [applied] : [applied, `Annulé le ${producedAt(latest.undoneAt)}. Rien à annuler.`];
});

const undoTitle = computed(() => `Annuler le reclassement du ${new Date(props.reclassification.latest.createdAt).toLocaleDateString('fr-FR')}\u00a0?`);

const basis = computed(() => {
    if (staleReport.value) {
        return staleReport.value.basis;
    }

    return props.report ? `D’après le rapport du ${producedAt(props.report.createdAt)}\u00a0:` : '';
});

const rows = computed(() => RECLASSIFIED_TYPES.map(({ value, label }) => ({
    value, label, figures: props.types.find(({ type }) => type === value),
})));

watch(() => props.report?.id, () => (failure.value = null));

function ask(action) {
    failure.value = null;
    asked.value = action;
}

function focusRenounce(event) {
    event.preventDefault();
    event.target.querySelector('[data-renounce]').focus();
}

/**
 * Tells whether the page was read again. A failure is said in the card, not by the dialog of Inertia.
 */
const readAgain = () => new Promise((resolve) => {
    let isRead = false;

    router.reload({
        onSuccess: () => (isRead = true),
        onHttpException: () => false,
        onNetworkError: () => false,
        onFinish: () => resolve(isRead),
    });
});

async function close(notice) {
    failure.value = notice;
    running.value = false;
    asked.value = null;
    await nextTick();
    (messages.value?.querySelector('[role="alert"]') ?? heading.value)?.focus();
}

async function run(url, toastFor) {
    running.value = true;

    try {
        const { data } = await axios.post(url);
        const isStateRead = await readAgain();

        toasts.show(toastFor(data));
        await close(isStateRead ? null : STALE_STATE);
    } catch (error) {
        await close(isOutOfRequests(error) ? TOO_MANY_REQUESTS : failureNotice(error, await readAgain()));
    }
}

const apply = () => run(ENDPOINT, (data) => (data.id === null
    ? { title: 'Rien à changer', description: 'Chaque élément a déjà l’extension et l’origine attendues.', tone: 'info' }
    : { title: 'Reclassement appliqué', description: updatedElements(data.elements), tone: 'success' }));

const undo = () => run(`${ENDPOINT}/${props.reclassification.latest.id}/undo`, (data) => (
    { title: 'Reclassement annulé', description: restoredElements(data.elements), tone: 'success' }));
</script>
