<template>
    <EmptyState :icon="ChartColumn" title="Aucun rapport produit" message="Le rapport compare chaque élément actif aux preuves versionnées.">
        <template #action>
            <Button data-action="produce" variant="primary" :loading="producing" @click="emit('produce')">Produire le rapport</Button>
        </template>
    </EmptyState>
</template>

<script setup>
import { ChartColumn } from 'lucide-vue-next';
import Button from '../ui/Button.vue';
import EmptyState from '../ui/EmptyState.vue';

defineProps({ producing: { type: Boolean, default: false } });

const emit = defineEmits(['produce']);
</script>
