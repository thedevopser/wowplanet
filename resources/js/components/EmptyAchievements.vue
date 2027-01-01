<template>
    <EmptyState :icon="Trophy" :title="$t(`${keyPrefix}.title`, { expansion })" :message="$t(`${keyPrefix}.message`, { expansion })">
        <template v-if="reason === PREDATES_ACHIEVEMENTS" #action>
            <Button size="sm" :href="localizedUrl(FIRST_ACHIEVEMENTS_PATH)">{{ $t(`${keyPrefix}.action`) }}</Button>
        </template>
    </EmptyState>
</template>

<script setup>
import { computed } from 'vue';
import { Trophy } from 'lucide-vue-next';
import { useLocalizedUrl } from '../composables/useLocalizedUrl';
import Button from './ui/Button.vue';
import EmptyState from './ui/EmptyState.vue';

// Mirror of EmptyAchievementsReason.
const PREDATES_ACHIEVEMENTS = 'predates_achievements';
const FIRST_ACHIEVEMENTS_PATH = '/base-de-donnees/hauts-faits/wrath';

const props = defineProps({
    reason: { type: String, required: true },
    expansion: { type: String, required: true },
});

const { localizedUrl } = useLocalizedUrl();

const keyPrefix = computed(() => `database.achievements.empty.${props.reason}`);
</script>
