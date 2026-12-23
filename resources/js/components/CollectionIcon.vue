<template>
    <div :class="sizeClass" class="relative shrink-0 overflow-hidden rounded-ui-sm border border-default">
        <img
            v-if="src && !errored"
            :src="src"
            :alt="alt"
            :width="pixels"
            :height="pixels"
            :class="sizeClass"
            class="object-cover"
            :loading="loading"
            @error="errored = true"
        />
        <div
            v-else
            :class="[sizeClass, fallbackTextClass]"
            class="flex items-center justify-center bg-surface-raised font-semibold text-muted"
        >{{ fallback }}</div>
    </div>
</template>

<script setup>
import { ref } from 'vue';

const PIXELS = Object.freeze({ sm: 32, lg: 40 });

const props = defineProps({
    src: { type: String, default: null },
    alt: { type: String, default: '' },
    fallback: { type: String, default: '?' },
    size: { type: String, default: 'sm' },
    loading: { type: String, default: 'lazy', validator: (value) => ['lazy', 'eager'].includes(value) },
});

const errored = ref(false);

const sizeClass = props.size === 'lg' ? 'size-10' : 'size-8';
const pixels = PIXELS[props.size] ?? PIXELS.sm;
const fallbackTextClass = props.size === 'lg' ? 'text-sm' : 'text-xs';
</script>
