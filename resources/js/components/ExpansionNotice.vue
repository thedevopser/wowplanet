<template>
    <div v-if="visible" role="region" :aria-label="$t('expansion_notice.label')" class="border-b border-default bg-surface-raised">
        <div class="mx-auto flex max-w-7xl items-center gap-3 px-4 py-2 md:px-6">
            <Icon :icon="Info" size="sm" class="shrink-0 text-info" />
            <p class="min-w-0 flex-1 text-sm text-default">
                {{ $t('expansion_notice.text') }}
                <a :href="localizedUrl(FAQ_QUESTION)" class="font-medium underline underline-offset-2 hover:text-accent">{{ $t('expansion_notice.action') }}</a>
            </p>
            <IconButton :icon="X" :label="$t('expansion_notice.dismiss')" :title="$t('expansion_notice.dismiss')" @click="dismissAndMoveFocus" />
        </div>
    </div>
</template>

<script setup>
import { Info, X } from 'lucide-vue-next';
import { useExpansionNotice } from '../composables/useExpansionNotice';
import { useLocalizedUrl } from '../composables/useLocalizedUrl';
import Icon from './ui/Icon.vue';
import IconButton from './ui/IconButton.vue';

const FAQ_QUESTION = '/faq#comment-sont-datees-les-extensions';

const { localizedUrl } = useLocalizedUrl();
const { visible, dismiss } = useExpansionNotice();

// The button that had the focus goes away with the notice.
function dismissAndMoveFocus() {
    dismiss();
    document.getElementById('main-content')?.focus({ preventScroll: true });
}
</script>
