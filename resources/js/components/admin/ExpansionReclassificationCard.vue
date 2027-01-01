<template>
    <Card as="section" class="space-y-4 p-4 sm:p-6">
        <div>
            <h2 ref="heading" tabindex="-1" class="font-display text-2xl font-semibold text-default focus:outline-none">Reclassement</h2>
            <p class="mt-1 max-w-prose text-sm text-muted">
                Donne à chaque quête, haut fait et recette actif l’extension que le rapport propose, et enregistre son origine.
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

        <div v-if="isReportOlder" class="rounded-ui-md border border-info bg-surface p-4 text-sm text-default">
            <p class="font-semibold">Le rapport affiché date d’avant ce reclassement.</p>
            <p class="mt-1 text-muted">
                Produisez-en un nouveau : il ne doit plus compter aucun écart sur les quêtes, les hauts faits et les recettes.
            </p>
        </div>

        <Button
            data-action="reclassify"
            class="w-full sm:w-auto"
            :variant="inForce ? 'secondary' : 'primary'"
            :disabled="refusal !== null"
            :aria-describedby="refusal ? noticeId(refusal) : undefined"
            @click="ask"
        >
            Appliquer le reclassement
        </Button>

        <div class="border-t border-default pt-4 text-sm">
            <h3 class="font-semibold text-default">Dernier reclassement</h3>
            <p class="mt-1 tabular-nums text-muted">{{ latestLabel }}</p>
        </div>

        <Dialog v-model:open="isConfirming" title="Appliquer le reclassement&nbsp;?" :description="basis" :busy="applying" @open-auto-focus="focusRenounce">
            <table v-if="!isReportOlder" class="w-full text-sm">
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
            <template #footer>
                <span ref="renounce" class="contents">
                    <Button :disabled="applying" @click="isConfirming = false">Ne pas appliquer</Button>
                </span>
                <Button variant="primary" :loading="applying" @click="apply">Appliquer</Button>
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

const BORDERS = Object.freeze({ warning: 'border-warning', danger: 'border-danger' });

const props = defineProps({
    // What the server announces: the refusal to expect, and the last reclassification.
    reclassification: { type: Object, required: true },
    report: { type: Object, default: null },
    // The figures of the report, by type.
    types: { type: Array, default: () => [] },
});

const toasts = useToastStore();
const id = useId();
const heading = useTemplateRef('heading');
const messages = useTemplateRef('messages');
const renounce = useTemplateRef('renounce');

const isConfirming = ref(false);
const applying = ref(false);
const failure = ref(null);

const formatNumber = (value) => value.toLocaleString('fr-FR');
const updatedElements = (elements) => `${formatNumber(elements)} élément${elements > 1 ? 's' : ''} mis à jour`;
const noticeId = ({ reason }) => `${id}-${reason}`;

const inForce = computed(() => props.reclassification.latest !== null && props.reclassification.latest.undoneAt === null);

const isReportOlder = computed(() => inForce.value && props.report !== null
    && new Date(props.report.createdAt) <= new Date(props.reclassification.latest.createdAt));

const refusal = computed(() => (props.reclassification.refusal ? refusalNotice(props.reclassification.refusal) : null));

const notices = computed(() => [failure.value?.reason === refusal.value?.reason ? null : failure.value, refusal.value].filter(Boolean));

const latestLabel = computed(() => {
    const { latest } = props.reclassification;

    return latest === null ? 'Aucun reclassement appliqué.' : `Appliqué le ${producedAt(latest.createdAt)} · ${updatedElements(latest.elements)}`;
});

const basis = computed(() => {
    if (isReportOlder.value) {
        return 'Le rapport date d’avant le dernier reclassement : ses écarts ne valent plus.';
    }

    return props.report ? `D’après le rapport du ${producedAt(props.report.createdAt)}\u00a0:` : '';
});

const rows = computed(() => RECLASSIFIED_TYPES.map(({ value, label }) => ({
    value, label, figures: props.types.find(({ type }) => type === value),
})));

watch(() => props.report?.id, () => (failure.value = null));

function ask() {
    failure.value = null;
    isConfirming.value = true;
}

function focusRenounce(event) {
    event.preventDefault();
    renounce.value?.querySelector('button').focus();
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
    applying.value = false;
    isConfirming.value = false;
    await nextTick();
    (messages.value?.querySelector('[role="alert"]') ?? heading.value)?.focus();
}

async function apply() {
    applying.value = true;

    try {
        const { data } = await axios.post('/api/admin/expansion-reclassifications');
        const isStateRead = await readAgain();

        toasts.show(data.id === null
            ? { title: 'Rien à changer', description: 'Chaque élément a déjà l’extension et l’origine attendues.', tone: 'info' }
            : { title: 'Reclassement appliqué', description: updatedElements(data.elements), tone: 'success' });
        await close(isStateRead ? null : STALE_STATE);
    } catch (error) {
        await close(isOutOfRequests(error) ? TOO_MANY_REQUESTS : failureNotice(error, await readAgain()));
    }
}
</script>
