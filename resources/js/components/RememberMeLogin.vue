<template>
    <div class="inline-flex flex-col gap-1">
        <Button :href="login" external variant="primary">
            <Icon :icon="LogIn" size="sm" />
            {{ $t('nav.login') }}
        </Button>
        <Checkbox v-model="remember" :label="$t('auth.remember.label')" :hint="$t('auth.remember.hint')" />
    </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { LogIn } from 'lucide-vue-next';
import Button from './ui/Button.vue';
import Checkbox from './ui/Checkbox.vue';
import Icon from './ui/Icon.vue';
import { useActiveLocale } from '../composables/useActiveLocale';
import { loginOrigin, loginUrl } from '../utils/auth';

const locale = useActiveLocale();
const page = usePage();
const remember = ref(true);

const login = computed(() => loginUrl(locale.value, { ...loginOrigin(page.component, page.url), remember: remember.value }));
</script>
