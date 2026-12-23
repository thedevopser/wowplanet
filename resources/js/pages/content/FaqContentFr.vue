<template>
    <!-- Q1 : Qu'est-ce que WowPlanet ? -->
    <section id="quest-ce-que-wowplanet">
        <h2>Qu&rsquo;est-ce que WowPlanet&nbsp;?</h2>
        <p>
            WowPlanet est un <strong>site fan gratuit et non officiel</strong> de suivi de progression
            pour World of Warcraft. Il vous permet de visualiser en d&eacute;tail la progression de vos personnages
            et de comparer vos accomplissements avec la base de donn&eacute;es compl&egrave;te du jeu &mdash; enti&egrave;rement en fran&ccedil;ais.
        </p>
        <p>
            Les donn&eacute;es sont issues de l&rsquo;API officielle Blizzard et couvrent&nbsp;:
        </p>
        <ul class="sm:columns-3">
            <li>
                Montures ({{ formatNumber(counts.mounts) }})
            </li>
            <li>
                Mascottes ({{ formatNumber(counts.pets) }})
            </li>
            <li>
                Hauts-faits ({{ formatNumber(counts.achievements) }})
            </li>
            <li>
                Qu&ecirc;tes ({{ formatNumber(counts.quests) }})
            </li>
            <li>
                D&eacute;corations
            </li>
            <li>
                M&eacute;tiers &amp; R&eacute;putations
            </li>
        </ul>

    </section>

    <!-- Q2 : Comment importer mes personnages ? -->
    <section id="comment-importer-mes-personnages">
        <h2>Comment importer mes personnages&nbsp;?</h2>
        <p>
            Cliquez sur <strong>&laquo;&nbsp;Se connecter avec Battle.net&nbsp;&raquo;</strong> en haut du site.
            Une fois authentifi&eacute;, <strong>tous vos personnages</strong> sont automatiquement import&eacute;s et synchronis&eacute;s.
            Aucune configuration manuelle n&rsquo;est n&eacute;cessaire.
        </p>
        <EditorialNotice tone="info">
                <strong>Cross-personnage&nbsp;:</strong>
                Les hauts-faits et les r&eacute;putations sont agr&eacute;g&eacute;s au niveau du compte (<em>account-wide</em>).
                Pour les qu&ecirc;tes et les recettes de m&eacute;tiers, WowPlanet vous indique sur quel autre personnage
                un &eacute;l&eacute;ment est d&eacute;j&agrave; compl&eacute;t&eacute; gr&acirc;ce &agrave; la mention
                <strong>&laquo;&nbsp;disponible sur un autre personnage&nbsp;&raquo;</strong>.
            </EditorialNotice>

    </section>

    <!-- Q3 : Qu'est-ce que le score compte ? -->
    <section id="quest-ce-que-le-score">
        <h2>Qu&rsquo;est-ce que le score compte&nbsp;?</h2>
        <p>
            Le score compte est une <strong>note globale sur 100</strong> qui &eacute;value votre progression
            sur l&rsquo;ensemble de vos personnages. Depuis la <strong>formule v2</strong>, il est calcul&eacute;
            sur <strong>{{ scoreDimensions.length }}&nbsp;dimensions</strong>&nbsp;:
        </p>
        <ul class="sm:columns-3">
            <li v-for="dimension in scoreDimensions" :key="dimension" data-score-dimension>{{ $t(`score.dimension.${dimension}`) }}</li>
        </ul>
        <p>
            La <strong>garde-robe</strong> et les <strong>raids</strong> sont arriv&eacute;s
            avec la v2&nbsp;: si votre note a baiss&eacute;, c&rsquo;est que la barre est simplement mont&eacute;e. Les raids sont
            not&eacute;s &agrave; la <strong>difficult&eacute; maximale atteinte</strong>, boss par boss&nbsp;:
            un raid termin&eacute; en normal vaut la moiti&eacute; du m&ecirc;me raid termin&eacute; en mythique.
        </p>
        <p>
            Une dimension <strong>sans aucune donn&eacute;e</strong> — vous ne raidez pas, vous n&rsquo;avez pas
            de m&eacute;tier — ne compte pas pour z&eacute;ro&nbsp;: elle sort du calcul et son poids est redistribu&eacute;.
            Le <strong>PvP n&rsquo;entre pas</strong> dans le score&nbsp;: il ne concerne qu&rsquo;une partie des
            joueurs et p&eacute;naliserait injustement les profils PvE. Il reste consultable dans son onglet et dans les classements.
        </p>
        <p>
            Le r&eacute;sultat est visualis&eacute; sous forme de <strong>radar chart</strong> et peut &ecirc;tre
            <strong>partag&eacute; sur Discord</strong>.
            Acc&eacute;dez-y apr&egrave;s connexion depuis <strong>Mon compte</strong>, onglet <strong>&laquo;&nbsp;Score du compte&nbsp;&raquo;</strong>.
        </p>

    </section>

    <!-- Q4 : Peut-on utiliser le site sans se connecter ? -->
    <section id="peut-on-utiliser-le-site">
        <h2>Peut-on utiliser le site sans se connecter&nbsp;?</h2>
        <p>
            <strong>Oui, absolument.</strong> Plusieurs fonctionnalit&eacute;s sont accessibles sans connexion Battle.net&nbsp;:
        </p>
        <ul>
            <li>
                La <a href="/base-de-donnees">base de donn&eacute;es compl&egrave;te</a> (montures, hauts-faits, qu&ecirc;tes, mascottes, d&eacute;corations, professions)
            </li>
            <li>
                Les <a href="/classements-pvp">classements PvP</a> de la saison en cours
            </li>
            <li>
                La fiche publique d&rsquo;un personnage, depuis le lien de sa fiche ou depuis les classements PvP
            </li>
        </ul>
        <p>
            La connexion Battle.net est n&eacute;cessaire uniquement pour importer vos propres personnages,
            acc&eacute;der au score compte et g&eacute;rer vos t&acirc;ches.
        </p>

    </section>

    <!-- Q5 : Comment fonctionnent les tâches quotidiennes ? -->
    <section id="comment-fonctionnent-les-taches-quotidiennes">
        <h2>Comment fonctionnent les t&acirc;ches quotidiennes&nbsp;?</h2>
        <p>
            WowPlanet vous permet de cr&eacute;er des <strong>t&acirc;ches personnalis&eacute;es</strong> pour chacun de vos personnages
            afin de suivre vos objectifs r&eacute;currents (coffres de cl&eacute;s mythiques, qu&ecirc;tes mondiales, etc.).
        </p>
        <ul>
            <li>
                <strong>Quotidiennes</strong>&nbsp;: R&eacute;initialis&eacute;es automatiquement chaque jour &agrave; 4 h UTC
            </li>
            <li>
                <strong>Hebdomadaires</strong>&nbsp;: R&eacute;initialis&eacute;es automatiquement chaque mercredi &agrave; 4 h UTC
            </li>
            <li>
                <strong>Mensuelles</strong>&nbsp;: R&eacute;initialis&eacute;es automatiquement le 1er de chaque mois &agrave; 4 h UTC
            </li>
        </ul>
        <p>
            C&rsquo;est l&rsquo;heure de la remise &agrave; z&eacute;ro de Blizzard en Europe, toute l&rsquo;ann&eacute;e&nbsp;: 5 h &agrave; Paris en hiver, 6 h en &eacute;t&eacute;.
        </p>
        <p>
            Acc&eacute;dez &agrave; vos t&acirc;ches via le <strong>bouton en bas &agrave; droite</strong> de l&rsquo;&eacute;cran.
            Un compteur vous indique le nombre de t&acirc;ches en attente.
        </p>

    </section>
</template>

<script setup>
import EditorialNotice from '../../components/EditorialNotice.vue';
import { useLocaleFormat } from '../../composables/useLocaleFormat';

defineProps({
    counts: { type: Object, required: true },
    scoreDimensions: { type: Array, required: true },
});

const { formatNumber } = useLocaleFormat();
</script>
