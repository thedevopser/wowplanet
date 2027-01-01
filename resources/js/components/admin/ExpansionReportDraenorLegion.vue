<template>
    <Card as="section" class="space-y-4 p-4 sm:p-6">
        <div>
            <h2 id="draenor-legion-list" class="font-display text-2xl font-semibold text-default">Draenor ou Légion ?</h2>
            <p v-if="all > 0" class="mt-1 max-w-prose text-sm text-muted">
                Blizzard situe ces {{ formatNumber(all) }} hauts faits dans l’une des deux extensions, sans dire laquelle.
                L’ordre des identifiants place Draenor avant 10398 et Légion à partir de 10398.
                Il décide quand ATT ne répond ni Draenor ni Légion.
            </p>
        </div>

        <EmptyState
            v-if="all === 0"
            :icon="Check"
            title="Plus aucun haut fait à départager"
            message="Cet onglet compare les hauts faits que le site laisse « non classés ». Le reclassement leur a donné une extension."
        />
        <template v-else>
            <div class="grid gap-3 sm:grid-cols-3">
                <StatTile v-for="answer in ANSWERS" :key="answer.key" data-answer :label="answer.label" :value="formatNumber(comparison.counts[answer.key])" />
            </div>

            <div role="group" aria-label="Réponses" class="flex flex-wrap gap-2">
                <Button
                    v-for="scope in scopes"
                    :key="scope.value"
                    :data-scope="scope.value"
                    size="sm"
                    :variant="scope.value === comparison.scope ? 'primary' : 'secondary'"
                    :aria-pressed="String(scope.value === comparison.scope)"
                    @click="emit('filter', { scope: scope.value })"
                >
                    {{ scope.label }}
                    <span class="tabular-nums">{{ formatNumber(scope.count) }}</span>
                </Button>
            </div>

            <p role="status" class="text-sm tabular-nums text-muted">{{ countLabel(comparison) }}</p>

            <EmptyState v-if="comparison.items.length === 0" title="Aucun élément" />
            <ExpansionReportList v-else :items="comparison.items" :columns="COLUMNS" labelledby="draenor-legion-list" :busy="busy">
                <template #att="{ item }">
                    <ExpansionName v-if="item.att !== null" :expansion="item.att" :names="expansionNames" />
                    <span class="block text-xs text-subtle">{{ attProof(item) }}</span>
                </template>
                <template #identifier="{ item }"><ExpansionName :expansion="item.byIdentifier" :names="expansionNames" /></template>
                <template #answer="{ item }">
                    <span v-if="item.isSame" class="text-muted">Même réponse</span>
                    <Badge v-else tone="warning">Différent</Badge>
                </template>
                <template #proposed="{ item }">
                    <ExpansionName :expansion="item.proposed" :names="expansionNames" />
                    <span class="block text-xs font-normal text-subtle">{{ originLabel(item) }}</span>
                </template>
            </ExpansionReportList>

            <Pagination
                :page="comparison.page"
                :page-count="comparison.pageCount"
                label="Pages des hauts faits"
                @update:page="emit('filter', { scope: comparison.scope, page: $event })"
            />
        </template>
    </Card>
</template>

<script setup>
import { computed } from 'vue';
import { Check } from 'lucide-vue-next';
import Badge from '../ui/Badge.vue';
import Button from '../ui/Button.vue';
import Card from '../ui/Card.vue';
import EmptyState from '../ui/EmptyState.vue';
import Pagination from '../ui/Pagination.vue';
import StatTile from '../ui/StatTile.vue';
import ExpansionName from './ExpansionName.vue';
import ExpansionReportList from './ExpansionReportList.vue';
import { ALL_SCOPE, DIFFERENT_SCOPE, attProof, countLabel, originLabel } from '../../utils/expansionReport';

const ANSWERS = Object.freeze([
    { key: 'same', label: 'Même réponse' },
    { key: 'other', label: 'ATT dit l’autre extension' },
    { key: 'neither', label: 'ATT ne dit ni Draenor ni Légion' },
]);

const COLUMNS = Object.freeze([
    { key: 'att', label: 'D’après ATT' },
    { key: 'identifier', label: 'D’après l’identifiant' },
    { key: 'answer', label: 'Réponse' },
    { key: 'proposed', label: 'Proposée', class: 'font-semibold lg:min-w-48', wide: true },
]);

const props = defineProps({
    comparison: { type: Object, required: true },
    expansionNames: { type: Object, required: true },
    busy: { type: Boolean, default: false },
});

const emit = defineEmits(['filter']);

const formatNumber = (value) => value.toLocaleString('fr-FR');

const different = computed(() => props.comparison.counts.other + props.comparison.counts.neither);
const all = computed(() => props.comparison.counts.same + different.value);

const scopes = computed(() => [
    { value: DIFFERENT_SCOPE, label: 'Réponses différentes', count: different.value },
    { value: ALL_SCOPE, label: 'Tous', count: all.value },
]);
</script>
