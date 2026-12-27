<template>
    <div class="max-w-3xl space-y-6">
        <SectionHeader :title="$t('account.data.title')" />

        <Card as="section" class="space-y-4 p-6">
            <h3 class="font-semibold text-default">{{ $t('account.data.kept') }}</h3>
            <ul data-kept class="list-disc space-y-1 pl-5 text-sm text-default marker:text-subtle">
                <li v-for="item in KEPT_ITEMS" :key="item">{{ $t(`account.data.items.${item}`) }}</li>
            </ul>
            <p class="text-sm text-muted">{{ $t('account.data.logs') }}</p>
            <Link
                :href="localizedUrl('/privacy')"
                class="inline-flex min-h-11 items-center text-sm text-accent underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent"
            >{{ $t('account.data.privacy') }}</Link>
        </Card>

        <DangerZone />
    </div>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';
import { useLocalizedUrl } from '../../composables/useLocalizedUrl';
import Card from '../ui/Card.vue';
import SectionHeader from '../ui/SectionHeader.vue';
import DangerZone from './DangerZone.vue';

const KEPT_ITEMS = Object.freeze(['identity', 'token', 'characters', 'progress', 'choices', 'visits', 'logins', 'remembered']);

const { localizedUrl } = useLocalizedUrl();
</script>
