<template>
    <div class="flex min-h-[60vh] w-full flex-col items-center justify-center gap-6 py-12 text-center">
        <Head>
            <title>{{ $t('account.sign_in.page_title') }}</title>
        </Head>

        <Icon :icon="UserRound" size="lg" class="text-subtle" />
        <div class="space-y-2">
            <h1 class="font-display text-3xl font-bold text-default">{{ $t('account.sign_in.title') }}</h1>
            <p class="mx-auto max-w-md text-muted">{{ $t('account.sign_in.description') }}</p>
        </div>
        <RememberMeLogin data-sign-in />
    </div>
</template>

<script>
import AppLayout from '../layouts/AppLayout.vue';

export default {
    layout: AppLayout,
};
</script>

<script setup>
import { Head } from '@inertiajs/vue3';
import { UserRound } from 'lucide-vue-next';
import RememberMeLogin from '../components/RememberMeLogin.vue';
import Icon from '../components/ui/Icon.vue';
</script>
