<template>
    <section id="quest-ce-que-wowplanet">
        <h2>What is WowPlanet?</h2>
        <p>
            WowPlanet is a <strong>free, unofficial fan site</strong> that tracks your World of Warcraft progress.
            It shows the progress of your characters in detail and compares your accomplishments with the complete game database.
        </p>
        <p>
            The data comes from the official Blizzard API and covers:
        </p>
        <ul class="sm:columns-3">
            <li>Mounts ({{ formatNumber(counts.mounts) }})</li>
            <li>Pets ({{ formatNumber(counts.pets) }})</li>
            <li>Achievements ({{ formatNumber(counts.achievements) }})</li>
            <li>Quests ({{ formatNumber(counts.quests) }})</li>
            <li>Decor</li>
            <li>Professions &amp; Reputations</li>
        </ul>
    </section>

    <section id="comment-importer-mes-personnages">
        <h2>How do I import my characters?</h2>
        <p>
            Click <strong>&ldquo;Log in with Battle.net&rdquo;</strong> at the top of the site.
            Once you are logged in, <strong>all your characters</strong> are imported and synced automatically.
            No manual setup is needed.
        </p>
        <EditorialNotice tone="info">
            <strong>Across characters:</strong>
            Achievements and reputations are tracked at account level (<em>account-wide</em>).
            For quests and profession recipes, WowPlanet tells you which other character has already completed an entry
            with the note <strong>&ldquo;available on another character&rdquo;</strong>.
        </EditorialNotice>
    </section>

    <section id="quest-ce-que-le-score">
        <h2>What is the account score?</h2>
        <p>
            The account score is an <strong>overall rating out of 100</strong> that measures your progress
            across all your characters. Since <strong>formula v2</strong>, it is computed
            over <strong>{{ scoreDimensions.length }} dimensions</strong>:
        </p>
        <ul class="sm:columns-3">
            <li v-for="dimension in scoreDimensions" :key="dimension" data-score-dimension>{{ $t(`score.dimension.${dimension}`) }}</li>
        </ul>
        <p>
            <strong>Appearances</strong> and <strong>raids</strong> came with v2: if your rating went down, the bar simply went up.
            Raids are rated at the <strong>highest difficulty reached</strong>, boss by boss:
            a raid cleared in Normal is worth half of the same raid cleared in Mythic.
        </p>
        <p data-score-method>
            The weight of each dimension, what happens to a dimension without data and where PvP stands are detailed
            on the <a href="/en/about#score">About</a> page.
        </p>
        <p>
            The result is shown as a <strong>radar chart</strong> and can be <strong>shared on Discord</strong>.
            Find it after logging in under <strong>My account</strong>, in the <strong>&ldquo;Account score&rdquo;</strong> tab.
        </p>
    </section>

    <section id="comment-sont-datees-les-extensions">
        <h2>How are expansions dated?</h2>
        <p>
            A quest or an achievement is listed under the expansion <strong>that added it to the game</strong>, not the expansion
            of the zone it takes place in. For example, the quest &ldquo;The Wolf and The Kodo&rdquo; takes place in Durotar,
            a zone from the original game, but it arrived with Cataclysm: it counts towards Cataclysm.
        </p>
        <p>
            This date comes from the game data, compared from one version to the next. Where that is not enough, it is completed
            with data from AllTheThings, a community-run addon. A recipe follows the <strong>profession tier</strong> it is learned in,
            even if it was added later.
        </p>
        <p>
            An entry that nothing can date appears under <strong>&ldquo;Uncategorized&rdquo;</strong>.
            It counts towards the totals and the score like any other.
        </p>
        <EditorialNotice v-if="hasReclassification" tone="info">
            <strong>Why the totals per expansion have changed:</strong>
            quests used to be sorted by zone, and more than half of the achievements had no expansion.
            Some expansions therefore gain entries and others lose some. Classic and The Burning Crusade no longer have achievements,
            because these were introduced with Wrath of the Lich King. No entry has been removed, and everything you have completed still counts.
        </EditorialNotice>
    </section>

    <section id="peut-on-utiliser-le-site">
        <h2>Can I use the site without logging in?</h2>
        <p>
            <strong>Yes, absolutely.</strong> Several features are available without a Battle.net login:
        </p>
        <ul>
            <li>
                The <a href="/en/database">complete database</a> (mounts, achievements, quests, pets, decor, professions)
            </li>
            <li>
                The <a href="/en/pvp-leaderboards">PvP leaderboards</a> of the current season
            </li>
        </ul>
        <p>
            A Battle.net login is needed to import your characters, open their sheets,
            see your account score and manage your tasks. A character sheet is only visible to its owner.
        </p>
    </section>

    <section id="comment-fonctionnent-les-taches-quotidiennes">
        <h2>How do daily tasks work?</h2>
        <p>
            WowPlanet lets you create <strong>custom tasks</strong> for each of your characters
            to track your recurring goals (Mythic Keystone vaults, world quests, and so on).
        </p>
        <ul>
            <li>
                <strong>Daily</strong>: reset automatically every day at 4:00 UTC
            </li>
            <li>
                <strong>Weekly</strong>: reset automatically every Wednesday at 4:00 UTC
            </li>
            <li>
                <strong>Monthly</strong>: reset automatically on the 1st of each month at 4:00 UTC
            </li>
        </ul>
        <p>
            This is the time of the Blizzard reset in Europe, all year round: 5:00 in Paris in winter, 6:00 in summer.
        </p>
        <p>
            Open your tasks with the <strong>button at the bottom right</strong> of the screen.
            A counter shows how many tasks are pending.
        </p>
    </section>
</template>

<script setup>
import EditorialNotice from '../../components/EditorialNotice.vue';
import { useLocaleFormat } from '../../composables/useLocaleFormat';

defineProps({
    counts: { type: Object, required: true },
    scoreDimensions: { type: Array, required: true },
    hasReclassification: { type: Boolean, default: false },
});

const { formatNumber } = useLocaleFormat();
</script>
