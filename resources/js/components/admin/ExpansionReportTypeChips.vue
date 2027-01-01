<template>
    <div role="group" aria-label="Type" class="flex flex-wrap gap-2">
        <Button
            v-for="choice in choices"
            :key="choice.value"
            :data-choose-type="choice.value ?? 'all'"
            size="sm"
            :variant="choice.value === type ? 'primary' : 'secondary'"
            :aria-pressed="String(choice.value === type)"
            @click="emit('choose', choice.value)"
        >
            {{ choice.label }}
            <span v-if="hints" class="tabular-nums">{{ hints[choice.value ?? 'all'] }}</span>
        </Button>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import Button from '../ui/Button.vue';
import { ELEMENT_TYPES } from '../../utils/expansionReport';

const props = defineProps({
    // Null for every type.
    type: { type: String, default: null },
    types: { type: Array, default: () => ELEMENT_TYPES },
    withAll: { type: Boolean, default: false },
    // What to say next to each type, and under `all` for every type.
    hints: { type: Object, default: null },
});

const emit = defineEmits(['choose']);

const choices = computed(() => [...(props.withAll ? [{ value: null, label: 'Tous' }] : []), ...props.types]);
</script>
