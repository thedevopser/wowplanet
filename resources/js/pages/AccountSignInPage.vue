<template>
    <div class="flex min-h-[60vh] w-full flex-col items-center justify-center gap-6 py-12 text-center">
        <Head>
            <title>{{ $t('account.sign_in.page_title') }}</title>
        </Head>

        <Icon :icon="UserRound" size="lg" class="text-subtle" />
        <div class="space-y-2">
            <h1 class="font-display text-3xl font-bold text-default">{{ $t('account.sign_in.title') }}</h1>
            <p class="max-w-md text-muted">{{ $t('account.sign_in.description') }}</p>
        </div>
        <Button data-sign-in :href="login" external variant="primary">
            <Icon :icon="LogIn" size="sm" />
            {{ $t('account.sign_in.action') }}
        </Button>
    </div>
</template>

<script>
import AppLayout from '../layouts/AppLayout.vue';

export default {
    layout: AppLayout,
};
</script>

<script setup>
import { computed } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import { LogIn, UserRound } from 'lucide-vue-next';
import Button from '../components/ui/Button.vue';
import Icon from '../components/ui/Icon.vue';
import { useActiveLocale } from '../composables/useActiveLocale';
import { loginOrigin, loginUrl } from '../utils/auth';

const locale = useActiveLocale();
const page = usePage();

const login = computed(() => loginUrl(locale.value, loginOrigin(page.component, page.url)));
</script>
