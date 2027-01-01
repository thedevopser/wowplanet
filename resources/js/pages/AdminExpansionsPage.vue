<template>
    <div class="space-y-6">
        <Head>
            <title>Extensions - Administration WowPlanet</title>
        </Head>

        <div class="space-y-3">
            <AdminPageHeader
                title="Extensions"
                description="Ce qu’un reclassement changerait, preuves à l’appui, et son application. Produire un rapport ne modifie aucun élément du catalogue."
            >
                <template v-if="report" #actions>
                    <Button data-action="produce" :loading="producing" @click="askToProduce">Produire un nouveau rapport</Button>
                </template>
            </AdminPageHeader>
            <p v-if="report" data-role="produced" class="text-sm tabular-nums text-subtle">{{ producedLabel }}</p>
        </div>

        <div v-if="refusal" role="alert" class="rounded-ui-md border bg-surface p-4 text-sm text-default" :class="refusal.border">
            <p class="font-semibold">{{ refusal.message }}</p>
            <p v-if="refusal.file" class="mt-1 break-all font-mono text-xs text-muted">{{ refusal.file }}</p>
            <p v-if="report" class="mt-1 text-muted">Le rapport affiché reste le dernier produit.</p>
        </div>

        <div v-if="report" class="gap-3 sm:grid sm:grid-cols-3" :class="view === SUMMARY_VIEW ? 'grid' : 'hidden'">
            <StatTile v-for="tile in tiles" :key="tile.label" data-tile v-bind="tile" />
        </div>

        <Tabs :model-value="view" :tabs="TABS" label="Vues du rapport" @update:model-value="open({ view: $event })">
            <template #summary>
                <div class="space-y-6">
                    <ExpansionReportMissing v-if="!report" :producing="producing" @produce="produce" />
                    <ExpansionReclassificationCard
                        v-if="reclassification"
                        :reclassification="reclassification"
                        :report="report"
                        :types="summary?.types"
                    />
                    <ExpansionReportSummary
                        v-if="summary"
                        :summary="summary"
                        :expansion-names="expansionNames"
                        :missing-types="report.missingTypes"
                        @choose-type="open({ type: $event === DEFAULT_TYPE ? null : $event })"
                    />
                </div>
            </template>
            <template #changes>
                <ExpansionReportMissing v-if="!report" :producing="producing" @produce="produce" />
                <ExpansionReportChanges
                    v-else-if="changes"
                    :changes="changes"
                    :expansion-names="expansionNames"
                    :missing-types="report.missingTypes"
                    :busy="loading"
                    @filter="open({ view: CHANGES_VIEW, ...$event })"
                />
            </template>
            <template #disagreements>
                <ExpansionReportMissing v-if="!report" :producing="producing" @produce="produce" />
                <EmptyState v-else-if="!report.hasSample" :title="MISSING_DATA" />
                <ExpansionReportDisagreements
                    v-else-if="disagreements"
                    :disagreements="disagreements"
                    :expansion-names="expansionNames"
                    :busy="loading"
                    @filter="open({ view: DISAGREEMENTS_VIEW, ...$event })"
                />
            </template>
            <template #draenor-legion>
                <ExpansionReportMissing v-if="!report" :producing="producing" @produce="produce" />
                <EmptyState v-else-if="!report.hasSample" :title="MISSING_DATA" />
                <ExpansionReportDraenorLegion
                    v-else-if="draenorLegion"
                    :comparison="draenorLegion"
                    :expansion-names="expansionNames"
                    :busy="loading"
                    @filter="open({ view: DRAENOR_LEGION_VIEW, ...$event })"
                />
            </template>
            <template #sample>
                <ExpansionReportMissing v-if="!report" :producing="producing" @produce="produce" />
                <EmptyState v-else-if="!report.hasSample" :title="MISSING_DATA" />
                <ExpansionReportSample
                    v-else-if="sample"
                    :sample="sample"
                    :report="report"
                    :expansion-names="expansionNames"
                    :answers="answers"
                    :kept="isKept"
                    :busy="loading"
                    @choose-type="open({ view: SAMPLE_VIEW, type: $event === DEFAULT_TYPE ? null : $event })"
                    @answer="answer"
                />
            </template>
            <template #search>
                <ExpansionOriginSearch v-if="originSearch" :address="originSearch" :expansion-names="expansionNames" />
            </template>
        </Tabs>

        <Dialog v-model:open="isConfirming" title="Produire un nouveau rapport ?" :description="confirmation">
            <template #footer>
                <Button @click="isConfirming = false">Annuler</Button>
                <Button variant="danger" @click="confirmProduction">Produire et effacer</Button>
            </template>
        </Dialog>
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
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import axios from 'axios';
import AdminPageHeader from '../components/admin/AdminPageHeader.vue';
import ExpansionOriginSearch from '../components/admin/ExpansionOriginSearch.vue';
import ExpansionReclassificationCard from '../components/admin/ExpansionReclassificationCard.vue';
import ExpansionReportChanges from '../components/admin/ExpansionReportChanges.vue';
import ExpansionReportDisagreements from '../components/admin/ExpansionReportDisagreements.vue';
import ExpansionReportDraenorLegion from '../components/admin/ExpansionReportDraenorLegion.vue';
import ExpansionReportMissing from '../components/admin/ExpansionReportMissing.vue';
import ExpansionReportSample from '../components/admin/ExpansionReportSample.vue';
import ExpansionReportSummary from '../components/admin/ExpansionReportSummary.vue';
import Button from '../components/ui/Button.vue';
import Dialog from '../components/ui/Dialog.vue';
import EmptyState from '../components/ui/EmptyState.vue';
import StatTile from '../components/ui/StatTile.vue';
import Tabs from '../components/ui/Tabs.vue';
import { useToastStore } from '../stores/toasts';
import { useSampleAnswers } from '../composables/useSampleAnswers';
import {
    CHANGES_VIEW, DEFAULT_TYPE, DISAGREEMENTS_VIEW, DRAENOR_LEGION_VIEW, MISSING_DATA, SAMPLE_VIEW, SEARCH_VIEW, SUMMARY_VIEW,
    producedAt, reportUrl, shareRoundedDown, shareRoundedUp,
} from '../utils/expansionReport';

const TABS = Object.freeze([
    { value: SUMMARY_VIEW, label: 'Synthèse' },
    { value: CHANGES_VIEW, label: 'Écarts' },
    { value: DISAGREEMENTS_VIEW, label: 'Désaccords' },
    { value: DRAENOR_LEGION_VIEW, label: 'Draenor ou Légion' },
    { value: SAMPLE_VIEW, label: 'Échantillon' },
    { value: SEARCH_VIEW, label: 'Recherche' },
]);

// The share of the catalogue left unclassified above which the project stops.
const STOP_PERCENT = 1;

const HTTP_CONFLICT = 409;
const HTTP_UNPROCESSABLE = 422;

const props = defineProps({
    view: { type: String, required: true },
    expansionNames: { type: Object, required: true },
    report: { type: Object, default: null },
    totals: { type: Object, default: null },
    summary: { type: Object, default: null },
    changes: { type: Object, default: null },
    disagreements: { type: Object, default: null },
    draenorLegion: { type: Object, default: null },
    sample: { type: Object, default: null },
    originSearch: { type: Object, default: null },
    // Read for the summary alone, with or without a report.
    reclassification: { type: Object, default: null },
});

const toasts = useToastStore();

const producing = ref(false);
const loading = ref(false);
const refusal = ref(null);
const isConfirming = ref(false);

const { answers, isKept, answer } = useSampleAnswers(() => props.report);

const formatNumber = (value) => value.toLocaleString('fr-FR');

const producedLabel = computed(() => `Produit le ${producedAt(props.report.createdAt)} · preuves ${props.report.fingerprint}`);

const tiles = computed(() => {
    const { active, moved, proposedUnclassified } = props.totals;
    const isStopped = proposedUnclassified * 100 > active * STOP_PERCENT;
    const goal = `${100 - STOP_PERCENT}\u202f%`;
    const elements = `${formatNumber(proposedUnclassified)} élément${proposedUnclassified > 1 ? 's' : ''}`;

    return [
        {
            label: 'Origine vérifiable',
            value: shareRoundedDown(active - proposedUnclassified, active),
            note: isStopped ? `Objectif non tenu : ${goal}` : `objectif : ${goal}`,
            alert: isStopped,
        },
        {
            label: 'Non classés',
            value: shareRoundedUp(proposedUnclassified, active),
            note: isStopped ? `Arrêt : ${elements}, plus de ${STOP_PERCENT}\u202f%` : `${elements} · arrêt au-delà de ${STOP_PERCENT}\u202f%`,
            alert: isStopped,
        },
        { label: 'Changeraient d’extension', value: formatNumber(moved), note: `sur ${formatNumber(active)} éléments actifs` },
    ];
});

const answerCount = computed(() => Object.keys(answers.value).length);

const confirmation = computed(() => (answerCount.value > 1
    ? `Il tire un autre échantillon : vos ${answerCount.value} réponses seront effacées. Copiez d’abord le bilan si vous voulez les garder.`
    : 'Il tire un autre échantillon : votre réponse sera effacée. Copiez d’abord le bilan si vous voulez la garder.'));

// The server answers with the list of the address: what is shown stays until it arrives.
function open(target) {
    router.visit(reportUrl(target), {
        preserveState: true,
        preserveScroll: true,
        onStart: () => (loading.value = true),
        onFinish: () => (loading.value = false),
    });
}

function refusalOf(error) {
    const status = error.response?.status;

    if (status === HTTP_CONFLICT) {
        return { border: 'border-warning', message: 'Un import est en cours. Le rapport se produit une fois l’import terminé.' };
    }

    if (status === HTTP_UNPROCESSABLE) {
        return { border: 'border-danger', message: 'Rapport non produit : fichier absent ou illisible.', file: error.response.data.file };
    }

    return { border: 'border-danger', message: 'Rapport non produit. Réessayez dans un instant.' };
}

function askToProduce() {
    if (answerCount.value > 0) {
        isConfirming.value = true;

        return;
    }

    produce();
}

function confirmProduction() {
    isConfirming.value = false;
    produce();
}

async function produce() {
    producing.value = true;
    refusal.value = null;

    try {
        await axios.post('/api/admin/expansion-reports');
    } catch (error) {
        refusal.value = refusalOf(error);
        producing.value = false;

        return;
    }

    router.visit(reportUrl({ view: props.view }), {
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => toasts.show({ title: 'Rapport produit', tone: 'success' }),
        onFinish: () => (producing.value = false),
    });
}
</script>
