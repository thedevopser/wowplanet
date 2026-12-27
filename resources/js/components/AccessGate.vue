<template>
    <div class="flex min-h-[60vh] w-full flex-col items-center justify-center gap-6 py-12 text-center">
        <Icon :icon="refused ? UserX : LockKeyhole" size="lg" class="text-subtle" />

        <div class="space-y-2">
            <component :is="`h${level}`" class="font-display text-2xl font-bold text-default sm:text-3xl">
                {{ refused ? $t('character.refused.title') : $t('character.gate.title') }}
            </component>
            <p class="mx-auto max-w-md text-muted">{{ refused ? $t('character.refused.message', character) : $t('character.gate.message') }}</p>
        </div>

        <RememberMeLogin v-if="!refused" />

        <template v-else>
            <section v-if="ownCharacters.length" data-own-characters class="w-full max-w-2xl space-y-3">
                <component :is="`h${level + 1}`" class="text-lg font-semibold text-default">{{ $t('character.refused.yours') }}</component>
                <ul class="grid grid-cols-1 gap-3 text-left sm:grid-cols-3">
                    <li v-for="own in ownCharacters" :key="`${own.realmSlug}/${own.name}`" class="min-w-0">
                        <MyCharacterCard :character="own" compact />
                    </li>
                </ul>
            </section>

            <Button :href="localizedUrl('/mon-compte')">{{ $t('character.refused.all') }}</Button>

            <p class="text-sm text-muted">
                {{ $t('character.refused.recent') }}
                <a :href="refreshUrl" class="inline-flex min-h-11 items-center rounded-ui-sm text-accent underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">{{ $t('character.refused.refresh') }}</a>
            </p>
        </template>
    </div>
</template>

<script>
// The values of SheetAccess on the server that close the sheet.
export const GATE_VARIANTS = Object.freeze(['anonymous', 'refused']);
</script>

<script setup>
import { computed } from 'vue';
import { LockKeyhole, UserX } from 'lucide-vue-next';
import { useAccountRefreshUrl } from '../composables/useAccountRefreshUrl';
import { useLocalizedUrl } from '../composables/useLocalizedUrl';
import MyCharacterCard from './MyCharacterCard.vue';
import RememberMeLogin from './RememberMeLogin.vue';
import Button from './ui/Button.vue';
import Icon from './ui/Icon.vue';

const props = defineProps({
    variant: { type: String, required: true, validator: (value) => GATE_VARIANTS.includes(value) },
    // The character asked for, as { name, realm }: only a refusal names it.
    character: { type: Object, default: () => ({ name: '', realm: '' }) },
    ownCharacters: { type: Array, default: () => [] },
    // Level of the title: the gate is a page of its own, except where it is only shown as an example.
    level: { type: Number, default: 1 },
});

const { localizedUrl } = useLocalizedUrl();
const refreshUrl = useAccountRefreshUrl();

const refused = computed(() => props.variant === 'refused');
</script>
