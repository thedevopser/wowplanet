<template>
    <div class="text-left" :class="{ 'opacity-50': disabled }">
        <label :for="id" class="flex min-h-11 items-center gap-3 text-base text-default" :class="disabled ? 'cursor-not-allowed' : 'cursor-pointer'">
            <span class="relative inline-flex size-5 shrink-0">
                <input
                    :id="id"
                    v-model="checked"
                    type="checkbox"
                    :disabled="disabled"
                    :aria-describedby="hint ? hintId : undefined"
                    class="peer size-5 cursor-[inherit] appearance-none rounded-ui-sm border border-strong bg-surface transition-colors duration-fast
                        checked:border-accent checked:bg-accent
                        focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent"
                >
                <Icon :icon="Check" size="sm" class="pointer-events-none absolute inset-0 m-auto text-on-accent opacity-0 peer-checked:opacity-100" />
            </span>
            {{ label }}
        </label>
        <p v-if="hint" :id="hintId" class="pl-8 text-sm text-subtle">{{ hint }}</p>
    </div>
</template>

<script setup>
import { useId } from 'vue';
import { Check } from 'lucide-vue-next';
import Icon from './Icon.vue';

defineProps({
    label: { type: String, required: true },
    hint: { type: String, default: '' },
    disabled: { type: Boolean, default: false },
});

const checked = defineModel({ type: Boolean, default: false });
const id = useId();
const hintId = useId();
</script>
