<template>
    <div class="space-y-6">
        <Head>
            <title>Rapport des extensions - Administration WowPlanet</title>
        </Head>

        <div class="space-y-3">
            <AdminPageHeader
                title="Rapport des extensions"
                description="Ce qu’un reclassement changerait, preuves à l’appui. Produire un rapport ne modifie aucun élément du catalogue."
            >
                <template v-if="report" #actions>
                    <Button data-action="produce" :loading="producing" @click="produce">Produire un nouveau rapport</Button>
                </template>
            </AdminPageHeader>
            <p v-if="report" data-role="produced" class="text-sm tabular-nums text-subtle">{{ producedLabel }}</p>
        </div>

        <div v-if="refusal" role="alert" class="rounded-ui-md border bg-surface p-4 text-sm text-default" :class="refusal.border">
            <p class="font-semibold">{{ refusal.message }}</p>
            <p v-if="refusal.file" class="mt-1 break-all font-mono text-xs text-muted">{{ refusal.file }}</p>
            <p v-if="report" class="mt-1 text-muted">Le rapport affiché reste le dernier produit.</p>
        </div>

        <EmptyState
            v-if="!report"
            :icon="ChartColumn"
            title="Aucun rapport produit"
            message="Le rapport compare chaque élément actif aux preuves versionnées."
        >
            <template #action>
                <Button data-action="produce" variant="primary" :loading="producing" @click="produce">Produire le rapport</Button>
            </template>
        </EmptyState>

        <template v-else>
            <div v-if="totals.proposedUnclassified > 0" data-role="partial" class="rounded-ui-md border border-warning bg-surface p-4 text-sm text-default">
                <p class="font-semibold">Rapport partiel</p>
                <p class="mt-1 max-w-prose text-muted">
                    {{ formatNumber(totals.proposedUnclassified) }} éléments attendent la deuxième source (ATT). Ne pas s’en servir pour reclasser.
                </p>
            </div>

            <div class="gap-3 sm:grid sm:grid-cols-3" :class="view === SUMMARY_VIEW ? 'grid' : 'hidden'">
                <StatTile data-tile label="Datés par Blizzard" :value="formatNumber(totals.datedByBlizzard)" :note="`sur ${formatNumber(totals.active)} éléments`" />
                <StatTile data-tile label="Déplacés" :value="formatNumber(totals.moved)" />
                <StatTile data-tile label="Non classés" :value="formatNumber(totals.proposedUnclassified)" note="sans ATT" />
            </div>

            <Tabs :model-value="view" :tabs="TABS" label="Vues du rapport" @update:model-value="open({ view: $event })">
                <template #summary>
                    <ExpansionReportSummary
                        v-if="summary"
                        :summary="summary"
                        :expansion-names="expansionNames"
                        :missing-types="report.missingTypes"
                        @choose-type="open({ type: $event === DEFAULT_SUMMARY_TYPE ? null : $event })"
                    />
                </template>
                <template #changes>
                    <ExpansionReportChanges
                        v-if="changes"
                        :changes="changes"
                        :expansion-names="expansionNames"
                        :missing-types="report.missingTypes"
                        :busy="loading"
                        @filter="open({ view: CHANGES_VIEW, ...$event })"
                    />
                </template>
            </Tabs>
        </template>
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
import { ChartColumn } from 'lucide-vue-next';
import AdminPageHeader from '../components/admin/AdminPageHeader.vue';
import ExpansionReportChanges from '../components/admin/ExpansionReportChanges.vue';
import ExpansionReportSummary from '../components/admin/ExpansionReportSummary.vue';
import Button from '../components/ui/Button.vue';
import EmptyState from '../components/ui/EmptyState.vue';
import StatTile from '../components/ui/StatTile.vue';
import Tabs from '../components/ui/Tabs.vue';
import { useToastStore } from '../stores/toasts';
import { CHANGES_VIEW, DEFAULT_SUMMARY_TYPE, SUMMARY_VIEW, reportUrl } from '../utils/expansionReport';

const TABS = Object.freeze([
    { value: SUMMARY_VIEW, label: 'Synthèse' },
    { value: CHANGES_VIEW, label: 'Écarts' },
]);

const HTTP_CONFLICT = 409;
const HTTP_UNPROCESSABLE = 422;

const props = defineProps({
    view: { type: String, required: true },
    expansionNames: { type: Object, required: true },
    report: { type: Object, default: null },
    totals: { type: Object, default: null },
    summary: { type: Object, default: null },
    changes: { type: Object, default: null },
});

const toasts = useToastStore();

const producing = ref(false);
const loading = ref(false);
const refusal = ref(null);

const formatNumber = (value) => value.toLocaleString('fr-FR');

const producedLabel = computed(() => {
    const producedAt = new Date(props.report.createdAt);
    const day = producedAt.toLocaleDateString('fr-FR');
    const time = producedAt.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });

    return `Produit le ${day} à ${time} · preuves ${props.report.fingerprint}`;
});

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
