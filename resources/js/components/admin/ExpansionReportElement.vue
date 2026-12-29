<template>
    <div class="min-w-0">
        <a
            :href="wowheadUrl(element.type, element)"
            target="_blank"
            rel="noopener"
            class="inline-flex min-h-11 items-center font-semibold text-accent underline-offset-4 hover:underline lg:min-h-0
                focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent"
        >
            <span>{{ element.name }}<span class="sr-only"> {{ $t('common.new_tab') }}</span></span>
        </a>
        <p class="text-xs tabular-nums text-subtle">{{ TYPE_NAMES[element.type] }} {{ element.id }}</p>
    </div>
</template>

<script setup>
import { wowheadUrl } from '../../utils/wowhead';

const TYPE_NAMES = Object.freeze({ quest: 'Quête' });

defineProps({
    element: { type: Object, required: true },
});
</script>
