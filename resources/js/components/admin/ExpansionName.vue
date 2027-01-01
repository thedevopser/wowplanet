<template>
    <Badge v-if="tone" :tone="tone">{{ label }}</Badge>
    <span v-else>{{ label }}</span>
</template>

<script setup>
import { computed } from 'vue';
import Badge from '../ui/Badge.vue';
import { UNCLASSIFIED_EXPANSION } from '../../utils/expansions';
import { expansionLabel, isInvalidExpansion } from '../../utils/expansionReport';

const props = defineProps({
    // Null for an element that has no expansion at all.
    expansion: { type: Number, default: null },
    names: { type: Object, required: true },
});

const label = computed(() => expansionLabel(props.expansion, props.names));

const tone = computed(() => {
    if (isInvalidExpansion(props.expansion, props.names)) {
        return 'danger';
    }

    return props.expansion === UNCLASSIFIED_EXPANSION ? 'warning' : null;
});
</script>
