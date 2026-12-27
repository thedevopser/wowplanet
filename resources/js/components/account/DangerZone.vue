<template>
    <Card as="section" class="space-y-4 border-danger! p-6">
        <h3 class="font-semibold text-default">{{ $t('account.delete.title') }}</h3>
        <p class="text-sm text-muted">{{ $t('account.delete.description') }}</p>
        <Dialog
            v-model:open="open"
            :title="$t('account.delete.dialog_title')"
            :description="$t('account.delete.dialog_body')"
            :busy="deleting"
            @open-auto-focus="focusField"
        >
            <template #trigger>
                <Button data-delete variant="danger">{{ $t('account.delete.title') }}</Button>
            </template>

            <form :id="formId" class="space-y-4" @submit.prevent="erase">
                <div>
                    <label :for="fieldId" class="mb-1 block text-sm font-medium text-default">{{ label }}</label>
                    <input
                        :id="fieldId"
                        ref="field"
                        v-model="typed"
                        type="text"
                        autocomplete="off"
                        autocapitalize="off"
                        spellcheck="false"
                        :disabled="deleting"
                        class="min-h-11 w-full rounded-ui-md border border-strong bg-surface px-3 text-base text-default focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent disabled:opacity-50"
                    >
                </div>
                <div v-if="failed" ref="failure" tabindex="-1" class="focus:outline-none">
                    <ErrorState :message="$t('account.delete.failed')" @retry="erase" />
                </div>
            </form>

            <template #footer>
                <Button data-cancel :disabled="deleting" @click="open = false">{{ $t('account.delete.cancel') }}</Button>
                <Button data-confirm variant="danger" type="submit" :form="formId" :disabled="!confirmed" :loading="deleting">
                    {{ $t('account.delete.confirm') }}
                </Button>
            </template>
        </Dialog>
    </Card>
</template>

<script setup>
import { computed, nextTick, ref, useId, useTemplateRef, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { useLocalizedUrl } from '../../composables/useLocalizedUrl';
import { useTranslate } from '../../composables/useTranslate';
import Button from '../ui/Button.vue';
import Card from '../ui/Card.vue';
import Dialog from '../ui/Dialog.vue';
import ErrorState from '../ui/ErrorState.vue';

const t = useTranslate();
const page = usePage();
const { localizedUrl } = useLocalizedUrl();

const formId = useId();
const fieldId = useId();
const field = useTemplateRef('field');
const failure = useTemplateRef('failure');

const open = ref(false);
const typed = ref('');
const deleting = ref(false);
const failed = ref(false);

const battletag = computed(() => page.props.auth?.battletag ?? '');
const label = computed(() => (battletag.value === ''
    ? t('account.delete.confirm_label_fallback')
    : t('account.delete.confirm_label', { battletag: battletag.value })));

// Mirror of ErasureConfirmation on the server, which decides.
const normalized = (value) => value.trim().toLowerCase();
const confirmed = computed(() => normalized(typed.value) === normalized(battletag.value || t('account.delete.confirm_word')));

watch(open, () => {
    typed.value = '';
    failed.value = false;
});

function focusField(event) {
    event.preventDefault();
    field.value?.focus();
}

async function erase() {
    if (!confirmed.value || deleting.value) {
        return;
    }

    deleting.value = true;
    failed.value = false;

    try {
        await axios.post('/api/account/data/delete', { confirmation: typed.value });
    } catch {
        deleting.value = false;
        failed.value = true;
        await nextTick();
        failure.value?.focus();

        return;
    }

    // A full page load drops everything the browser still holds about the player.
    window.location.assign(localizedUrl('/'));
}
</script>
