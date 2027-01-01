# Composables Vue

Fonctions de composition réutilisables dans `resources/js/composables/`.

---

## `useTheme` (`composables/useTheme.js`)

Choix et thème effectif du visiteur, partagés par tous les composants.

```js
import { useTheme } from '../composables/useTheme';

const { choice, effective, setChoice, toggle } = useTheme();
```

- `choice` : `system`, `dark` ou `light`. Avant le montage, il vient de la prop partagée `theme`, que le serveur a lue dans le cookie ; le rendu SSR et l'hydratation voient donc la même valeur.
- `effective` : `dark` ou `light`. Pour `system`, il vaut `dark` tant que la préférence du système n'est pas connue, comme au rendu serveur, puis la suit.
- `setChoice(value)` applique le choix à `<html>`, le retient dans `localStorage` et dans le cookie `wowplanet-theme` (un an, `SameSite=Lax`). Une valeur hors des trois choix lève une `InvalidThemeChoiceError`.
- `toggle()` bascule vers l'inverse du thème effectif, en choix explicite. C'est ce qu'utilisent les deux boutons du header.

`startThemeSync()`, appelée une fois par `AppLayout` au montage, relit la préférence du système et s'y abonne, reprend le choix enregistré, et recopie dans le cookie le choix d'un visiteur qui ne l'avait qu'en `localStorage`. L'état du module n'est écrit que dans le navigateur : un rendu serveur ne peut pas faire fuir le thème d'un visiteur vers un autre.

---

## `useFlashToasts` (`composables/useFlashToasts.js`)

Affiche les messages `flash` du serveur dans la pile de toasts.

```js
import { watchFlashMessages } from '../composables/useFlashToasts';

const stop = watchFlashMessages(usePage(), useToastStore());
```

`HandleInertiaRequests` partage `flash.success` et `flash.error` avec chaque page. `watchFlashMessages()` montre ceux de la page courante, puis ceux qu'apporte chaque visite suivante : un succès en toast `success`, et une erreur en toast `error`, qui ne se ferme pas seul. Un message flash ne vit que le temps d'une réponse, et chaque visite apporte un nouvel objet `flash` : le même message n'est donc montré qu'une fois. `AppLayout` l'appelle au montage, jamais pendant le rendu serveur.

---

## `useAccountDataNotice` (`composables/useAccountDataNotice.js`)

Dit si la page doit prévenir que les données du compte ne sont plus à jour, et où les actualiser. Appelé par `AppLayout`, qui affiche `AccountDataNotice`.

```js
const { visible, accountDataAt, refreshUrl, dismiss } = useAccountDataNotice();
```

`visible` demande que `auth.blizzardAccess` vaille `expired`, que la page figure dans `ACCOUNT_DATA_PAGES` et que la notice n'ait pas été masquée. Une page qui se met à lire les données du compte s'ajoute à cette liste. `refreshUrl` vient de `useAccountRefreshUrl()` et suit la vue affichée, pour que le joueur y revienne ; le refus d'une fiche s'en sert aussi. `dismiss()` masque la notice pour la session du navigateur (`sessionStorage`) ; si le navigateur refuse son stockage, elle revient au chargement suivant.

---

## `useExpansionNotice` (`composables/useExpansionNotice.js`)

Dit si la page annonce le dernier reclassement des extensions, et comment fermer l'annonce. Appelé par `ExpansionNotice`.

```js
const { visible, dismiss } = useExpansionNotice();
```

`visible` suit la prop partagée `expansionNotice`, sauf si son `id` est celui qui a été fermé. `dismiss()` garde cet `id` 30 jours dans le cookie `wowplanet-expansion-notice`, que le serveur relit pour ne plus rendre l'annonce ; un nouveau reclassement, avec un autre `id`, l'affiche de nouveau. Le cookie est relu au montage : une page reprise de l'historique porte encore l'annonce fermée entre-temps.

---

## `useAccountComputation` (`composables/useAccountComputation.js`)

Une vue du compte dont le serveur calcule les données en arrière-plan (« À faire », « Semaine ») : elle interroge `endpoint` dès le montage, toutes les 2,5 s tant que la réponse dit `computing`, et garde cette réponse dans `computing` (étape, avancement, `jobId`). Une réponse 429 du limiteur de session est attendue dix secondes au lieu d'être affichée ; une réponse 502 donne `messages.failed`, toute autre erreur `messages.unavailable`.

```js
const { status, computing, data, errorMessage, refreshing, start, refresh } = useAccountComputation({
    endpoint: '/api/account/week',
    refreshEndpoint: '/api/account/week/refresh',
    messages: { failed: 'Le calcul a échoué.', unavailable: 'La semaine n’a pas pu être chargée.' },
});
```

`status` vaut `loading`, `computing`, `ready` (avec `data`) ou `error`. `start()` repart de zéro, `refresh()` poste sur `refreshEndpoint` puis repart, même si ce POST échoue. Le minuteur est arrêté au démontage.

## `useQueryParam` (`composables/useQueryParam.js`)

Un filtre d'onglet (extension, catégorie, zone) lu et écrit dans la chaîne de requête, pour qu'il se partage par lien.

```js
import { useQueryParam } from '../composables/useQueryParam';

const extension = useQueryParam('extension', 'all');
extension.value = 'tww'; // …?extension=tww
```

La valeur suit l'adresse de la page. L'écrire passe par `router.replace` d'Inertia, sans requête serveur et sans empiler l'historique ; les autres paramètres sont gardés, et revenir à la valeur par défaut retire le paramètre.

---

## `useExpansionChoice` (`composables/useExpansionChoice.js`)

L'extension affichée par un onglet de la fiche, gardée dans le paramètre `extension` de l'adresse.

```js
const expansionId = useExpansionChoice(() => store.character?.collections ?? {}, 'quests');
```

Sans paramètre, c'est l'extension la plus récente. C'est elle aussi quand l'adresse demande le groupe « Non classé » dans un onglet ou un métier qui n'en a pas.

## `useExpansionName` (`composables/useExpansionName.js`)

Rend une fonction qui nomme une extension du store. Les extensions gardent leur nom dans les deux langues, seul le groupe « Non classé » est traduit.

---

## `useSheetNavigation` (`composables/useSheetNavigation.js`)

Navigation interne à une fiche personnage.

```js
const { urlOf, show } = useSheetNavigation(() => props.realm, () => props.name);
show('collections', 'montures');
```

`urlOf(section, sub)` rend l'adresse d'une vue ; `show(section, sub)` y va par `router.push`, qui écrit l'URL et l'historique et met à jour les props `section` et `sub` sans requête. `DIMENSION_VIEWS` associe chaque dimension du score au sous-onglet qui la détaille.

---

## `useWowColor` (`composables/useWowColor.js`)

Couleurs du jeu adaptées au thème courant.

```js
import { useWowColor } from '../composables/useWowColor';
import { classColor } from '../utils/wowColors';

const { readable, safe } = useWowColor();
const color = safe(classColor, character.classId); // null pour une classe inconnue
const textColor = readable(color); // onDark ou onLight selon le thème
```

`readable(color)` rend la variante lisible (4,5:1) d'une couleur de `wowColors.js` pour le thème effectif, et suit ses changements : tout texte coloré par la classe, la qualité, la faction, le rang ou la dimension passe par elle. `safe(lookup, value)` applique une fonction de `wowColors.js` et rend `null` au lieu de lever `UnknownWowColorError` : Blizzard envoie parfois une valeur que le module ne connaît pas, que l'écran montre alors sans couleur.

---

## `useWowheadTooltips` (`composables/useWowheadTooltips.js`)

Active les infobulles Wowhead sur les liens détectés dans le DOM. L'intégration utilise `window.$WowheadPower` injecté par le script externe Wowhead (`whTooltips` configuré dans `inertia.js`).

**Utilisation**

```js
import { useWowheadTooltips } from '../composables/useWowheadTooltips';

// Dans setup()
const { refreshWowheadLinks } = useWowheadTooltips();
```

**Comportement**

- Appelle automatiquement `$WowheadPower.refreshLinks()` après `onMounted` et `onUpdated` (via `nextTick`).
- Exposé `refreshWowheadLinks()` pour un rafraîchissement manuel si nécessaire. La même fonction est exportée seule, et `inertia.js` l'appelle après chaque navigation.
- `tooltips.js` est chargé en `defer` : une page peut s'afficher, ou une visite se terminer, avant qu'il ait tourné. Le rafraîchissement ne fait alors rien, le script analysant lui-même la page à son chargement.

> Ce composable est nécessaire dans tout composant qui affiche des liens Wowhead (hauts-faits, sorts, objets) car le DOM Vue est rendu après l'initialisation du script Wowhead.

---

## `useImportProgress` (`composables/useImportProgress.js`)

Suit un import de bout en bout pour le panneau d'administration : avancement, budget consommé, motif d'attente et journal qui défile.

**Utilisation**

```js
import { useImportProgress } from '../composables/useImportProgress';

const tracking = useImportProgress();

onMounted(() => tracking.attach());   // raccroche un import déjà en cours
onUnmounted(() => tracking.stop());

await tracking.start(jobId);          // suit un import qu'on vient de lancer
```

**Ce qu'il expose**

| Membre | Rôle |
|---|---|
| `jobId`, `status`, `isRunning` | Ce qui est suivi et où il en est |
| `stage`, `stageLabel`, `percent` | Étape en cours et avancement |
| `elapsedSeconds`, `etaSeconds` | Temps écoulé, temps restant estimé |
| `budget`, `waiting`, `steps` | Quota consommé, motif d'attente, détail par étape |
| `lines` | Journal, borné à `MAX_LOG_LINES` |
| `start(jobId)`, `attach()`, `stop()` | Suivre un import, en raccrocher un, cesser |

**Comportement**

- Interroge `GET /api/admin/import/{jobId}?cursor=` toutes les `POLL_INTERVAL_MS` (1 s) et n'accumule que le delta de journal rendu. L'intervalle est une constante exportée, pas un nombre au milieu d'un composant.
- `attach()` demande d'abord `GET /api/admin/import/current` : un import lancé depuis un autre onglet, un autre poste ou la ligne de commande est raccroché de la même façon.
- Cesse d'interroger dès que le serveur dit `completed`, `failed`, `cancelled` ou `not_found`, en gardant à l'écran le rapport de fin.
- **Un échec de requête n'interrompt pas le suivi** : une coupure d'une seconde est indiscernable d'un import qui continue, et c'est le serveur qui dit quand il finit.
- Le journal gardé en mémoire est borné à `MAX_LOG_LINES` (2 000 lignes) : un import volumineux ne fait pas enfler l'onglet.

> Le polling est un choix assumé — un seul administrateur, un objet observé qui dure des minutes — et le contrat « curseur plus delta » rend un passage ultérieur à SSE contenu.

---

## `useQueuePolling` (`composables/useQueuePolling.js`)

Tient à jour la section Queue de la page Santé sans recharger le reste du diagnostic : jobs pris et en attente, compteurs, jobs échoués.

**Utilisation**

```js
import { useQueuePolling } from '../composables/useQueuePolling';

const { queue, interrupted, now } = useQueuePolling(() => props.health.queue);
```

**Ce qu'il expose**

| Membre | Rôle |
|---|---|
| `queue` | La dernière section mesurée : celle de la page au départ, puis celle de `GET /api/admin/health/queue` |
| `interrupted` | Vrai quand la dernière mesure a échoué ; la mesure précédente reste affichée |
| `now` | L'heure du navigateur en secondes, avancée chaque seconde pour faire courir les durées entre deux mesures |

**Comportement**

- Mesure toutes les `BUSY_INTERVAL_MS` (5 s) tant qu'un job est pris ou en attente, toutes les `IDLE_INTERVAL_MS` (30 s) sinon : un job lancé après l'ouverture de l'onglet finit toujours par apparaître.
- **Jamais deux mesures en vol** : la suivante n'est programmée qu'à la réponse de la précédente, par un `setTimeout` et non un `setInterval`. FrankenPHP plante en dev sous requêtes concurrentes, et une réponse lente ne doit pas s'empiler.
- Un échec réseau garde la mesure affichée, lève `interrupted` et réessaie au rythme suivant.
- Onglet masqué (`visibilitychange`) : plus aucune mesure ni aucun tic d'horloge ; au retour, une mesure immédiate.
- Suit la source qu'on lui donne : quand la page recharge `health` (bouton « Rafraîchir », action sur un job échoué), la section rechargée remplace la mesure et règle le rythme.
- S'arrête avec la portée qui l'a créé (`onScopeDispose`), donc au démontage de la page.

## Langues : `useLocalizedUrl`, `useActiveLocale`, `useTranslate`, `useCatalogLocale`, `useLocaleFormat`, `useScoreLabels`

Les textes vivent dans `resources/lang/fr.json` et `resources/lang/en.json`, partagés avec Laravel, et s'affichent par `$t('clé')` dans les gabarits. `laravel-vue-i18n` est installé dans `inertia.js`, qui ne télécharge que la langue de la page et monte l'application une fois ses textes chargés, et dans `ssr.js`, de façon synchrone. La langue de la page vient de la prop partagée `locale` ; la table `resources/js/i18n/localizedRoutes.json`, lue aussi par le serveur, donne les chemins anglais.

- `useLocalizedUrl()` rend `locale` et `localizedUrl(chemin)` : un lien interne s'écrit avec son chemin français, le chemin de référence, et suit la langue dans laquelle la page est rendue, lue sur l'instance de traduction comme `useActiveLocale()` (`/base-de-donnees/montures` devient `/en/database/mounts`). Un chemin hors de la table (administration, authentification, lien externe) reste tel quel.
- `useActiveLocale()` rend la langue dans laquelle les textes sont rendus, lue sur l'instance de traduction, pour le formatage des nombres et des dates ; il ne dépend pas d'Inertia.
- `useTranslate()` rend la fonction de traduction pour les textes construits dans un script, comme les colonnes d'un tableau ; `useTranslateChoice()` celle des textes qui dépendent d'un nombre (`« 1 donjon restant|:count donjons restants »`).
- `useCatalogLocale()` rend ce qu'une page du catalogue affiche dans la langue de la page : `nameOf(entrée)` (`name_en`, à défaut `name_fr`), `categoryLabel()` et `sourceLabel()` (la taxonomie curée, écrite en anglais, n'est traduite que pour les pages françaises) `wowheadLink(chemin)` (`wowhead.com/fr` ou `wowhead.com`) et `wowheadUrl(type, objet)`, le lien d'une quête, d'un haut-fait ou d'une collection.
- `useLocaleFormat()` rend `formatNumber`, `formatScore`, `formatDate` et `compareNames` dans la langue de la page : plus aucun composant n'écrit `fr-FR` en dur. `formatDay` (`2027-03-31`) et `formatMonth` (`2027-03`) écrivent un jour ou un mois de calendrier sans le décaler selon le fuseau du lecteur.
- `useScoreLabels()` rend `rankLabel(rang)` et `dimensionLabel(clé)`. Le serveur nomme le rang en français, ce qui sert aussi de clé à sa couleur : seul son libellé est traduit.

Le lien de connexion se construit par `loginUrl(locale, origin)` (`utils/auth.js`), qui ajoute `?lang=en` sur une page anglaise pour que le joueur y revienne après Battle.net. `loginOrigin(component, url)` rend l'origine de la page courante telle que le serveur l'enregistre : `from=database` et la `list` de la liste de la base, `from=character` pour une fiche ou son écran de seuil, `from=account` pour le compte, et dans tous les cas `return`, le chemin de la page, sauf sur l'accueil, d'où une connexion mène au hub du compte. `trigger: 'refresh'` marque une actualisation du compte, et `remember: true` ajoute `remember=1` pour que l'appareil soit mémorisé. Le menu de connexion du bandeau, `RememberMeLogin` et le toast de session expirée passent par elle ; `watchFlashMessages(page, toasts, { t, loginUrl })` reçoit de même la traduction et ce lien.

Les appels XHR vers `/api` portent la langue de la page dans l'en-tête `X-App-Locale`, posé sur axios par `applyPageLocale()` (`resources/js/i18n/pageLocale.js`) au démarrage et à chaque changement de langue, qui règle aussi la langue des infobulles Wowhead.

En test, `tests/setup.js` installe la traduction en français pour tout montage ; `mountWithPlugins(composant, { locale: 'en' })` monte en anglais.

---

## `useOriginSearch` (`composables/useOriginSearch.js`)

Les résultats de la recherche que décrit l'adresse, pour l'onglet « Recherche » de `/admin/expansions`.

```js
const { results, busy, failed, load } = useOriginSearch(() => props.address);
```

La recherche part au montage, puis à chaque changement de l'adresse, et jamais pendant le rendu serveur. Les derniers résultats restent dans `results` pendant la suivante. Une réponse dépassée par une recherche plus récente est ignorée. Après un échec, `load()` refait la même demande.

---

## `useSampleAnswers` (`composables/useSampleAnswers.js`)

Garde les réponses données sur l'échantillon d'un rapport des extensions dans le `localStorage`, sous une clé formée de l'identifiant et de la date du rapport. Elles ne partent jamais au serveur.

```javascript
import { useSampleAnswers } from '../composables/useSampleAnswers';

const { answers, isKept, answer } = useSampleAnswers(() => props.report);
```

`answer(element, value)` note `right` ou `wrong`, et retire une réponse donnée deux fois. Ouvrir un rapport efface les réponses des plus anciens, jamais celles d'un plus récent : un retour arrière du navigateur peut réafficher un ancien rapport. Quand le navigateur refuse d'écrire, `isKept` passe à `false` et les réponses vivent le temps de la page.
