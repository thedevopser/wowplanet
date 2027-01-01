<template>
    <div class="min-w-0">
        <a
            :href="elementUrl(element)"
            target="_blank"
            rel="noopener"
            class="inline-flex min-h-11 items-center font-semibold underline-offset-4 hover:underline lg:min-h-0
                focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent"
        >
            <span class="text-accent">{{ element.name }}<span class="sr-only"> {{ $t('common.new_tab') }}</span></span>
        </a>
        <p v-if="element.otherName" class="text-xs text-subtle">{{ element.otherName }}</p>
        <p class="text-xs tabular-nums text-subtle">{{ elementType(element.type).singular }} {{ element.id }}</p>
    </div>
</template>

<script setup>
import { elementType, elementUrl } from '../../utils/expansionReport';

defineProps({
    element: { type: Object, required: true },
});
</script>
