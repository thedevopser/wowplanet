<template>
    <EditorialPage :sections="sections" :title="$t('about.title')" :lead="$t('about.lead')">
        <Head>
            <title>{{ meta.title }}</title>
            <meta name="description" :content="meta.description">
            <link rel="canonical" :href="meta.canonicalUrl">
            <meta property="og:type" :content="meta.ogType">
            <meta property="og:title" :content="meta.ogTitle">
            <meta property="og:description" :content="meta.ogDescription">
            <meta property="og:image" :content="meta.ogImage">
            <meta property="og:url" :content="meta.ogUrl">
            <meta property="og:site_name" content="WowPlanet">
            <meta property="og:locale" :content="$t('locale.og')">
            <meta name="twitter:card" content="summary_large_image">
            <meta name="twitter:title" :content="meta.ogTitle">
            <meta name="twitter:description" :content="meta.ogDescription">
            <meta name="twitter:image" :content="meta.ogImage">
        </Head>

        <section id="publisher">
            <h2>{{ $t('about.sections.publisher') }}</h2>
            <p v-for="(paragraph, index) in publisherParagraphs" :key="index">{{ paragraph }}</p>
        </section>

        <section id="data-sources">
            <h2>{{ $t('about.sections.data-sources') }}</h2>
            <p>{{ $t('about.sources.intro') }}</p>
            <template v-for="source in DATA_SOURCES" :key="source">
                <h3 class="mt-4">{{ $t(`about.sources.${source}.name`) }}</h3>
                <p>{{ $t(`about.sources.${source}.text`) }}</p>
            </template>
            <p v-if="lastImport" data-last-import class="mt-4">
                {{ $t('about.sources.last_import') }} <time :datetime="lastImport"><strong>{{ formattedLastImport }}</strong></time>
            </p>
        </section>

        <section id="score">
            <h2>{{ $t('about.sections.score') }}</h2>
            <p>{{ $t('about.score.intro') }}</p>
            <ul class="sm:columns-3">
                <li v-for="{ dimension, weight } in scoreWeights" :key="dimension" data-score-weight>
                    {{ $t(`score.dimension.${dimension}`) }} <strong>{{ formatPercent(weight) }}</strong>
                </li>
            </ul>
            <p>{{ $t('about.score.missing') }}</p>
            <p>{{ $t('about.score.pvp') }}</p>
        </section>

        <template #wide>
            <div class="mx-auto max-w-3xl">
                <DiscordInvite />
            </div>
        </template>
    </EditorialPage>
</template>

<script>
import AppLayout from '../layouts/AppLayout.vue';

const DATA_SOURCES = Object.freeze(['blizzard', 'db2', 'taxonomy', 'wowhead']);

const SECTION_IDS = Object.freeze(['publisher', 'data-sources', 'score']);

const PARAGRAPH_BREAK = /\n\s*\n/u;

export default {
    layout: AppLayout,
};
</script>

<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import DiscordInvite from '../components/DiscordInvite.vue';
import EditorialPage from '../components/EditorialPage.vue';
import { useLocaleFormat } from '../composables/useLocaleFormat';
import { useTranslate } from '../composables/useTranslate';

const props = defineProps({
    meta: { type: Object, required: true },
    // ISO 8601 end of the last successful import, null before the first one.
    lastImport: { type: String, default: null },
    // { dimension, weight } in display order, weights summing to 1.
    scoreWeights: { type: Array, required: true },
});

const t = useTranslate();
const { locale, formatDate } = useLocaleFormat();

const sections = computed(() => SECTION_IDS.map((id) => ({ id, title: t(`about.sections.${id}`) })));
const publisherParagraphs = computed(() => t('about.publisher.text').split(PARAGRAPH_BREAK));
const formattedLastImport = computed(() => formatDate(props.lastImport, { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' }));

const formatPercent = (weight) => weight.toLocaleString(locale.value, { style: 'percent', maximumFractionDigits: 0 });
</script>
