<template>
    <Card as="section" class="space-y-4 p-4 sm:p-6">
        <div>
            <h2 id="origin-search" class="font-display text-2xl font-semibold text-default">Extension et origine d’un élément</h2>
            <p class="mt-1 max-w-prose text-sm text-muted">Ce que le site affiche aujourd’hui, et la preuve enregistrée.</p>
        </div>

        <div ref="field">
            <SearchFilter
                v-model:search="text"
                :show-hide-toggle="false"
                placeholder="Nom ou identifiant"
                :debounce-ms="DEBOUNCE_MS"
                @search-debounced="searchFor"
            />
        </div>

        <ExpansionReportTypeChips with-all :types="ORIGIN_TYPES" :type="address.type" @choose="open({ type: $event })" />

        <ErrorState v-if="failed" title="La recherche n’a pas abouti" message="Réessayez dans un instant." @retry="load" />

        <div v-else-if="busy && !results" data-role="loading" aria-busy="true" class="space-y-5">
            <div v-for="row in SKELETON_ROWS" :key="row" class="space-y-2">
                <Skeleton shape="text" class="w-3/5" />
                <Skeleton shape="text" class="w-2/5" />
            </div>
        </div>

        <EmptyState v-else-if="!results" :icon="Search" title="Cherchez un élément" message="Son nom en français ou en anglais, ou son identifiant." />

        <div role="status" class="text-sm text-muted">
            <template v-if="results && items.length > 0">
                <p class="tabular-nums">{{ countLabel(results) }}</p>
                <p v-if="isOriginMissing" class="mt-1 max-w-prose">
                    Une origine manque tant que l’élément n’est pas passé par la règle. Le prochain reclassement l’enregistre.
                </p>
            </template>
            <EmptyState v-else-if="results" :icon="SearchX" title="Aucun élément trouvé" :message="emptyMessage">
                <template #action>
                    <Button v-if="address.type" @click="searchEveryType">Chercher dans tous les types</Button>
                    <Button v-else @click="clear">Effacer la recherche</Button>
                </template>
            </EmptyState>
        </div>

        <template v-if="results && items.length > 0">
            <ExpansionReportList :items="items" :columns="COLUMNS" labelledby="origin-search" :busy="busy">
                <template #expansion="{ item }"><ExpansionName :expansion="item.expansion" :names="expansionNames" /></template>
                <template #origin="{ item }">
                    <span
                        v-for="(line, index) in recordedOrigin(item, expansionNames)"
                        :key="line"
                        data-line
                        class="block"
                        :class="{ 'text-xs text-subtle': index > 0, 'text-muted': item.origin === null }"
                    >{{ line }}</span>
                </template>
            </ExpansionReportList>

            <Pagination :page="results.page" :page-count="results.pageCount" label="Pages de la recherche" @update:page="open({ page: $event })" />
        </template>
    </Card>
</template>

<script setup>
import { computed, ref, useTemplateRef, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { Search, SearchX } from 'lucide-vue-next';
import SearchFilter from '../SearchFilter.vue';
import Button from '../ui/Button.vue';
import Card from '../ui/Card.vue';
import EmptyState from '../ui/EmptyState.vue';
import ErrorState from '../ui/ErrorState.vue';
import Pagination from '../ui/Pagination.vue';
import Skeleton from '../ui/Skeleton.vue';
import ExpansionName from './ExpansionName.vue';
import ExpansionReportList from './ExpansionReportList.vue';
import ExpansionReportTypeChips from './ExpansionReportTypeChips.vue';
import { useOriginSearch } from '../../composables/useOriginSearch';
import { recordedOrigin } from '../../utils/expansionOrigin';
import { ORIGIN_TYPES, SEARCH_VIEW, countLabel, reportUrl } from '../../utils/expansionReport';

const DEBOUNCE_MS = 300;
const SKELETON_ROWS = 4;

const COLUMNS = Object.freeze([
    { key: 'expansion', label: 'Extension' },
    { key: 'origin', label: 'Origine', wide: true },
]);

const props = defineProps({
    // The text, the type and the page the address holds.
    address: { type: Object, required: true },
    expansionNames: { type: Object, required: true },
});

const text = ref(props.address.search);
const field = useTemplateRef('field');
const { results, busy, failed, load } = useOriginSearch(() => props.address);

const items = computed(() => results.value.items.map((element) => {
    const name = element.nameFr || element.nameEn;

    return { ...element, name, otherName: element.nameEn === name ? null : element.nameEn };
}));

const isOriginMissing = computed(() => items.value.some(({ origin }) => origin === null));

const emptyMessage = computed(() => (props.address.type
    ? 'D’autres types peuvent répondre à cette recherche.'
    : 'Seuls les quêtes, hauts faits et recettes actifs sont cherchés.'));

// Going back in the history changes the address without the field; typing changes the field first.
watch(() => props.address.search, (search) => {
    if (search !== text.value.trim()) {
        text.value = search;
    }
});

// The list comes from the API: the address and the history change without asking for the page.
function moveTo(visit, changes) {
    const address = { ...props.address, page: 1, ...changes };

    visit({
        url: reportUrl({ view: SEARCH_VIEW, ...address, search: address.search || null }),
        props: (current) => ({ ...current, originSearch: address }),
        preserveState: true,
        preserveScroll: true,
    });
}

const open = (changes) => moveTo((options) => router.push(options), changes);

// Each pause in the typing would otherwise be one more step back in the history.
function searchFor(typed) {
    const search = typed.trim();

    if (search !== props.address.search) {
        moveTo((options) => router.replace(options), { search });
    }
}

// The button that was pressed goes away with the empty list.
const focusField = () => field.value.querySelector('input').focus();

function clear() {
    text.value = '';
    searchFor('');
    focusField();
}

function searchEveryType() {
    open({ type: null });
    focusField();
}
</script>
