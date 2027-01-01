# Couche Http — Controllers et Middleware

Les controllers reçoivent la requête, délèguent aux services et rendent soit une page Inertia, soit une `JsonResponse`. Ils ne contiennent pas de logique métier. Tous étendent `Controller`, classe abstraite vide laissée par le squelette de Laravel.

---

## Deux fichiers de routes, deux natures de réponse

**`routes/web.php` porte les pages.** Chaque route rend un composant Inertia résolu par son nom dans `resources/js/pages/`. Le nom passé à `Inertia::render()` doit donc correspondre au nom du fichier `.vue`. Le premier chargement arrive en HTML complet, les navigations suivantes en JSON Inertia, sans rechargement.

**`routes/api.php` porte les endpoints XHR**, préfixés par `/api`. Ce sont les appels que le front lance après coup : onglets chargés à la demande, actions de l'utilisateur, pilotage du panneau d'administration. Le groupe `api` démarre la session, ce que Laravel ne fait pas par défaut, parce que ces endpoints en dépendent pour l'authentification et le limiteur par session.

**Un même contrôleur sert souvent les deux.** `CharacterController::page()` rend la fiche en page Inertia pour une visite, `CharacterController::show()` rend le même `CharacterProfileDTO` en JSON pour un rafraîchissement côté client. Les deux passent par le même service, et la forme servie est identique.

**La route catch-all ferme `web.php`.** `/{any}` rend la page 404 Inertia (`SeoController::notFound()`), avec un vrai statut 404, pour toute URL inconnue. Elle exclut `api/` et `docs/` par une expression régulière : une URL d'API inconnue garde la 404 JSON de Laravel, et la documentation locale reste servie. **Toute nouvelle route de premier niveau doit être déclarée avant elle**, sans quoi le catch-all l'avale et rend la 404 sans erreur.

---

## Authentification

Il n'y a **pas de garde Laravel, pas de modèle `User` authentifié et pas de middleware `auth`**. L'application n'a pas de comptes à elle : elle connaît des joueurs, identifiés par leur compte Battle.net et enregistrés dans `players` (voir [Joueur connu](12-joueur-connu.md)).

1. `AuthController::redirect()` valide l'origine et le chemin de retour du lien, les range en session avec un `state`, puis envoie vers Battle.net.
2. `AuthController::callback()` vérifie le `state`, échange le code contre un jeton, lit l'identité sur `oauth/userinfo`, puis enregistre le joueur et sa connexion par `PlayerRegistry`. Une réponse sans `sub` fait échouer la connexion.
3. Le callback régénère la session et y pose le `bnet_user_id` par `CurrentPlayer::open()`, avec `is_admin` si cet identifiant est celui d'`ADMIN_BNET_ID`. C'est la seule façon de devenir administrateur.

**Une session est authentifiée quand elle nomme un joueur dont la ligne `players` existe**, et `CurrentPlayer` est seul à le dire. Le jeton utilisateur n'est plus en session : il vit chiffré sur `players`. En dehors des endpoints de la fiche personnage, gardés par `character.owner`, et de l'administration, aucune route n'est protégée par un middleware : chaque action qui en a besoin vérifie elle-même, et rend un 401 JSON, ou une page qui invite à se connecter (`AccountSignInPage`).

Côté contrôleur, le point de passage est le trait `ResolvesBnetUser` : `getAuthenticatedUserId()` rend `CurrentPlayer::id()`, qui indexe les données applicatives (favoris, tâches, données croisées). `UserCharacterService::isAuthenticated()` fait le même test pour les contrôleurs qui ne manipulent pas l'identifiant.

L'alias `admin` (`EnsureIsAdmin`) protège les pages et l'API du panneau.

`HandleInertiaRequests` partage l'état de connexion avec toutes les pages (`auth.isAuthenticated`, `auth.isAdmin`, `auth.battletag`), l'état du jeton Battle.net (`auth.blizzardAccess`, `auth.accountDataAt`, voir [Jeton expiré](12-joueur-connu.md#jeton-expiré-et-actualisation)) et la mémorisation de l'appareil (`auth.rememberedDevice`, voir [Connexion mémorisée](12-joueur-connu.md#connexion-mémorisée)), plus les messages flash (`flash.success`, `flash.error`). C'est la seule source de cet état côté front : aucun endpoint ne le redonne. Il le lit sur `CurrentPlayer`, en base, sans appel sortant à Blizzard.

---

## Limiteurs de débit

Quatre limiteurs, définis dans `AppServiceProvider` :

| Limiteur | Quota | Clé | Porté par |
|---|---|---|---|
| `api` | 60 par minute | Adresse IP | La fiche personnage et ses onglets en JSON, réservés au propriétaire du personnage. |
| `character-page` | 20 par minute (`CHARACTER_PAGES_PER_MINUTE`) | Adresse IP | La page de la fiche personnage, en français comme en anglais, sur un même compteur. Une fiche coûte une vingtaine d'appels Blizzard : le plafond laisse un lecteur naviguer et empêche un robot de vider le quota horaire. |
| `authenticated` | 30 par minute | Session | Les endpoints liés au compte : auth, personnages, score, favoris, tâches. |
| `admin` | 180 par minute | Session | Pages et API du panneau d'administration, voir plus bas. |

Les limiteurs par adresse IP supposent que Laravel voit l'adresse du visiteur, pas celle de Traefik : `bootstrap/app.php` fait confiance à tout proxy (`trustProxies(at: '*')`) pour `X-Forwarded-For`, `-Port` et `-Proto`, ce qui ne vaut que parce que le conteneur n'est joignable que par le réseau de Traefik. Sans elle, tous les visiteurs partageraient un même compteur. `X-Forwarded-Host` n'est pas lu : l'hôte vient d'`APP_URL`.

Une page du site qui dépasse son limiteur rend la page Inertia `TooManyRequestsPage` en 429, avec les en-têtes `Retry-After` du limiteur, par `RenderTooManyRequests` (`app/Http/Exceptions/`), branché dans `bootstrap/app.php`. Un client JSON garde la réponse du framework.

Un limiteur par session ne tient que si la session persiste d'un appel à l'autre. En test, un appel JSON n'envoie de cookie qu'avec `withCredentials()` : sans lui, chaque requête ouvre une session neuve et échappe au limiteur.

---

## Controllers (`app/Http/Controllers/`)

### `AdminController`

Porte les endpoints JSON du panneau d'administration, appelés en XHR depuis ses pages. Toutes les routes sont protégées par le middleware `admin`.

**Dépendance** : `AdminService`

| Méthode | Route | Description |
|---|---|---|
| `status()` | `GET /api/admin/status` | Retourne si le mode maintenance est actif. |
| `import(Request)` | `POST /api/admin/import` | Met un import en file et rend son `jobId`. Prend `scope` (`all` ou `selection`), `stages` (toute étape de la chaîne, socle compris) et `mode` (`incremental` ou `forced`). Rend 409 si un import tourne déjà. |
| `importStatus(Request, string $jobId)` | `GET /api/admin/import/{jobId}` | Avancement d'un import, plus les lignes de journal apparues depuis `?cursor=`. |
| `currentImport()` | `GET /api/admin/import/current` | Le `jobId` de l'import en cours, ou `null`. Déclarée avant la route à paramètre, qui prendrait sinon `current` pour un identifiant. |
| `pauseImport(string $jobId)`, `resumeImport(string $jobId)`, `cancelImport(string $jobId)` | `POST /api/admin/import/{jobId}/pause`, `POST /api/admin/import/{jobId}/resume`, `POST /api/admin/import/{jobId}/cancel` | Pilote l'import en cours. L'ordre est posé par `AdminService` et lu par le job à la frontière de tranche suivante. Rend 409 si l'import n'est plus en cours. |
| `syncReference(Request, ReferenceCatalog)` | `POST /api/admin/reference/sync` | Met une synchronisation du socle en file. Prend `scope` (`all` ou `table`) et `table`, confronté au catalogue serveur. Rend 409 si un import tourne déjà. |
| `purgeReference(Request, ReferenceFileInventory)` | `POST /api/admin/reference/purge` | Retire des fichiers du magasin de référence et rend ce qui a été libéré. Prend `scope` (`obsolete` ou `selection`) et `files`. Rend 409 si un import tourne déjà. |
| `arbitrateTaxonomy(Request)` | `POST /api/admin/taxonomy/arbitrate` | Range ou réaffecte des entrées de collection, applique le rangement au catalogue et rend l'état de l'instantané versionné. Prend `entity`, `entries`, `category` et `source` — les deux derniers nuls rangent délibérément nulle part. Une entrée absente du catalogue rend un 422 avec `message` et `entries`. |
| `acceptTaxonomySuggestion(Request, PendingTaxonomyEntries)` | `POST /api/admin/taxonomy/accept-suggestion` | Range sous `category`, source vide, toutes les entrées en attente de `entity` qui portent cette catégorie suggérée — pas seulement la tranche affichée. Passe par le même arbitrage, donc une seule trace d'audit pour le lot. Une suggestion que personne ne porte rend `arbitrated: 0`. |
| `retryFailedJob(FailedJobs, string $uuid)` | `POST /api/admin/failed-jobs/{uuid}/retry` | Remet un job échoué dans sa queue, pour que le worker le rejoue. Rend 409 si un import tourne, 404 si le job est inconnu, 422 si sa charge utile ne se relit plus. |
| `forgetFailedJob(FailedJobs, string $uuid)` | `DELETE /api/admin/failed-jobs/{uuid}` | Supprime un job échoué sans le rejouer. Rend 404 si le job est inconnu. |
| `loadTaxonomySnapshot(TaxonomySnapshotMerge)` | `POST /api/admin/taxonomy/load` | Recharge l'instantané versionné en base, additivement, range aussitôt le catalogue d'après les entrées ajoutées, et rend leur nombre. |
| `downloadTaxonomySnapshot(TaxonomySnapshotExporter)` | `GET /api/admin/taxonomy/snapshot` | Télécharge l'instantané régénéré depuis la base, à verser au dépôt. Rend 422 si la taxonomie est vide. |
| `checkBuilds(BuildStatus)` | `POST /api/admin/build-check` | Rouvre les deux amonts sans attendre l'expiration du cache. Ne rend pas la comparaison : c'est le rechargement de la prop différée du tableau de bord qui la sert. |
| `clearCache()` | `POST /api/admin/clear-cache` | Vide tous les caches. |
| `maintenance(Request)` | `POST /api/admin/maintenance` | Active/désactive le mode maintenance. |
| `discord(Request)` | `POST /api/admin/discord` | Envoie un embed Discord. |

---

### `AuthController`

Le flux OAuth2 Battle.net, décrit plus haut.

| Méthode | Route | Description |
|---|---|---|
| `redirect(Request)` | `GET /auth/blizzard/redirect` | Retient en session (`auth.locale`) la langue de la page de départ, passée par le front en `?lang=en`, le français à défaut, et le `PendingLogin` validé depuis `from`, `list`, `trigger`, `remember` et `return`, puis redirige vers la page d'autorisation Battle.net. |
| `callback(Request, LocalizedUrls, CurrentPlayer)` | `GET /auth/blizzard/callback` | Reçoit le code, enregistre le joueur et sa connexion, mémorise l'appareil si le lien le demandait, régénère la session et redirige vers le `return` du lien, à défaut vers la page que le visiteur avait demandée avant de se connecter (`url.intended`), à défaut vers le hub du compte dans la langue de départ (`/mon-compte` ou `/en/my-account`). Seul un chemin du site est suivi, jamais une URL absolue, pour ne pas servir de redirection ouverte. Une actualisation (`trigger=refresh`) réussie revient avec le message flash `auth.notice.refreshed`. Un échec n'écrit rien en base, redirige vers l'accueil de la langue de départ avec un message flash d'erreur dans cette langue (`auth.login.*`), et garde la page retenue pour la tentative suivante. |

La déconnexion et le statut ne sont pas ici mais dans `UserCharacterController`.

---

### `UserCharacterController`

Les endpoints JSON liés au compte connecté, sous le limiteur `authenticated`.

**Dépendances** : `UserCharacterService`, `AccountScoreService`, `CrossCharacterService`

| Méthode | Route | Description |
|---|---|---|
| `logout(Request, CurrentPlayer, RememberedLoginRegistry)` | `POST /api/auth/logout` | Invalide la session, retire la connexion mémorisée de l'appareil et oublie son cookie, voir [La déconnexion](12-joueur-connu.md#la-déconnexion). |
| `index()` | `GET /api/user/characters` | Personnages du compte avec leur avatar. 401 sans connexion. |
| `classIcons()` | `GET /api/class-icons` | Icône de chaque classe, par identifiant. |
| `accountScore()` | `GET /api/account/score` | Score de compte, depuis le cache ou en cours de calcul. |
| `refreshAccountScore()` | `POST /api/account/score/refresh` | Invalide le score de compte pour le recalculer. |
| `crossCharacter(Request)` | `GET /api/account/cross-character` | Lance ou rend le calcul de progression sur tous les personnages. Passe au service le BattleTag de la session (`bnet_battletag`), qui étiquette le calcul dans la page Santé. |
| `crossCharacterStatus(string $jobId)` | `GET /api/account/cross-character/{jobId}` | État d'un calcul en cours. |
| `crossCharacterData()` | `GET /api/account/cross-character-data` | Données stockées du dernier calcul. |

---

### `AccountController`

Le hub « Mon compte », une seule page Inertia `AccountPage` à sept vues : `GET /mon-compte` (personnages), `/mon-compte/score`, `/mon-compte/classes`, `/mon-compte/a-faire`, `/mon-compte/semaine`, `/mon-compte/talebound` et `/mon-compte/donnees`, passées en prop `view` (`personnages`, `score`, `classes`, `a-faire`, `semaine`, `talebound`, `donnees`). Une vue inconnue rend la 404. Sans connexion, la page retient l'URL demandée en session sous `url.intended`, que le callback OAuth rouvrira, et rend `AccountSignInPage`, qui invite à se connecter avec Battle.net sur place. Les données de chaque vue arrivent ensuite par les endpoints de `UserCharacterController`, celles de « À faire » par `AccountTodoController`, celles de « Semaine » par `AccountWeekController`, et celles de « Talebound » par `AccountTaleboundController`. La vue « Données » n'en lit aucune : elle envoie la suppression à `AccountDataController`.

Le hub et son invitation à se connecter portent `meta.robots` à `noindex`, en 200 : un robot qui suit le lien « Mon compte » lit la consigne sur l'adresse même. Une redirection vers l'accueil ne la porterait pas, Google ne lisant pas les en-têtes d'une réponse 3xx, et lui faisait reprendre le title de l'accueil pour cette adresse. `/mon-compte` n'est donc plus exclu par `robots.txt`, qui empêcherait le robot de lire cette consigne. Les anciennes adresses `/my-characters`, `/my-score` et `/class-stats` redirigent en 301 vers leur vue et restent exclues par `robots.txt`.

### `AccountTodoController`

L'API de la page « À faire » du compte, sous le limiteur `authenticated`.

| Route | Réponse |
|---|---|
| `GET /api/account/todo` | Ce que rend `AccountTodoService::getOrCompute()`, sous le BattleTag de la session : 401 pour un visiteur, 502 quand le calcul inter-personnages a échoué, 200 sinon. |
| `POST /api/account/todo/refresh` | Relance les deux calculs du compte connecté ; 401 pour un visiteur. |

### `AccountWeekController`

L'API de la page « Semaine » du compte, sous le limiteur `authenticated`.

| Route | Réponse |
|---|---|
| `GET /api/account/week` | Ce que rend `WeeklyActivityService::getOrCompute()`, sous le BattleTag de la session : 401 pour un visiteur, 502 quand le calcul de la semaine a échoué, 200 sinon. |
| `POST /api/account/week/refresh` | Oublie la semaine calculée du compte connecté et le job attendu ; 401 pour un visiteur. |

### `AccountTaleboundController`

L'API de la vue « Talebound » du compte, sous le limiteur `authenticated`.

| Route | Réponse |
|---|---|
| `GET /api/account/talebound` | Ce que rend `TaleboundAccountService::get()` : 401 pour un visiteur, 200 sinon. |
| `POST /api/account/talebound/refresh` | Oublie la vue gardée du compte connecté, dans les deux langues ; 401 pour un visiteur. |

### `AccountDataController`

La suppression des données du joueur par lui-même, sous le limiteur `authenticated`. La règle et ce qui est effacé sont décrits dans [La suppression par le joueur](12-joueur-connu.md#la-suppression-par-le-joueur).

| Route | Réponse |
|---|---|
| `POST /api/account/data/delete` | Attend `confirmation`. 204 quand tout est effacé, la session invalidée et le cookie de connexion mémorisée oublié ; 401 pour un visiteur ; 422 quand la confirmation ne correspond pas ; 500 quand la transaction échoue. Rien n'est effacé dans les trois derniers cas. |

### `CharacterController`

La fiche personnage, sous ses deux formes.

**Dépendances** : `CharacterSheetGate`, `CurrentPlayer`, `CharacterProfileLookup`, `CrossCharacterService`, `CharacterSeoService`, `CharacterNamingRules`

| Méthode | Route | Description |
|---|---|---|
| `page(Request, string $realm, string $name, ?string $section, ?string $sub)` | `GET /character/{realm}/{name}/{section?}/{sub?}` | Page Inertia `CharacterPage`, avec le profil en prop `character`, ses métadonnées, `section` et `sub` (la vue demandée, voir `CharacterSheetView`), et `isOwner`, vrai dès que la fiche est servie. La fiche ne s'ouvre qu'à son propriétaire (`CharacterSheetGate`, voir [Accès à une fiche](12-joueur-connu.md#accès-à-une-fiche--charactersheetgate)) : tout autre visiteur reçoit la page `CharacterGatePage`, en 200 avec `variant` à `anonymous` pour un visiteur, sans rien du personnage, ou en 403 avec `variant` à `refused` pour un autre joueur, avec le nom et le royaume demandés, tels que l'adresse les écrit, et trois personnages au plus de son compte (`ownCharacters`). Toutes les vues d'une fiche partagent la même URL canonique, celle de base, et seule celle-ci figure au sitemap. Une URL qui n'est pas en minuscules, segments de section compris, est redirigée en 301 vers sa forme en minuscules. Un segment inconnu, ou un royaume et un nom qui ne peuvent pas exister (`CharacterNamingRules`), rendent la page introuvable, en 404, sans rien journaliser ni interroger Blizzard. Un personnage introuvable rend la même page avec `character` à `null` et un statut 404 ; s'il l'est pour Blizzard (`CharacterNotFoundException`), il n'est journalisé qu'au niveau information, toute autre erreur l'est en erreur. Quand Blizzard est saturé (`BlizzardUnavailableException`), la même page vide porte `unavailable` à vrai, avec un statut 503 et l'en-tête `Retry-After`, et le cas est journalisé en avertissement. Chacun de ces journaux porte le royaume, le nom, l'adresse du visiteur (`ip`), telle que Laravel la voit derrière Traefik, et son `User-Agent` (`user_agent`) : ensemble, ils distinguent un robot d'un lecteur quand le quota s'épuise. |
| `show(Request, string $realm, string $name)` | `GET /api/character/{realm}/{name}` | Le même `CharacterProfileDTO` en JSON, pour le seul propriétaire (`character.owner`). 404 quand l'API échoue ; 503 avec `Retry-After` quand Blizzard est saturé. |

Les deux lisent le profil chez Blizzard par `CharacterProfileLookup::find()` et le fusionnent au passage dans les données croisées du compte (`CrossCharacterService::mergeCurrentCharacter()`). La règle de propriété passe avant : la fiche d'un autre joueur créditerait le compte d'une progression qu'il n'a pas faite. Un échec de cette fusion n'est que journalisé : il ne doit jamais empêcher d'afficher la fiche.

---

### `CharacterFavoriteController`

Les favoris de l'utilisateur connecté, par `ResolvesBnetUser` et `CharacterFavoriteService`. 401 sans connexion.

| Méthode | Route | Description |
|---|---|---|
| `index()` | `GET /api/character-favorites` | Les favoris dans leur ordre. |
| `store(Request)` | `POST /api/character-favorites` | Ajoute un favori (`realm_slug`, `character_name`). 422 avec le maximum quand la limite est atteinte (`FavoriteLimitReachedException`). |
| `destroy(string $realm, string $name)` | `DELETE /api/character-favorites/{realm}/{name}` | Retire un favori. |

---

### `TalentController`

Sert l'onglet talents de la fiche personnage.

**Dépendances** : `BlizzardApiClient`, `TalentAggregator`

| Méthode | Route | Description |
|---|---|---|
| `show(string $realm, string $name)` | `GET /api/character/{realm}/{name}/talents` | Arbre de talents de la spécialisation active, avec le loadout actif. 404 sans spécialisation active ou sans arbre, 500 si l'API échoue. |

Trois appels à l'API : les spécialisations du personnage, la spécialisation jouable qui donne l'identifiant de l'arbre, puis l'arbre lui-même et le media de chacun de ses sorts. Les deux derniers sont des données statiques, mis en cache une semaine :

| Clé | Contenu |
|---|---|
| `playable_spec:{specId}` | L'identifiant de l'arbre. Le store Redis rend les nombres en chaîne, d'où la conversion à la lecture. |
| `talent_tree:v2:{treeId}:{specId}` | La réponse décodée de l'arbre et la carte `spellId → icône`, pas des objets : le contenu se relit à l'identique sur le store `array` comme sur Redis, et survit à un changement de classe. `v2` écarte les entrées de l'ancien format, où les icônes étaient injectées dans l'arbre. |
| `spell_icon:{spellId}` | L'icône d'un sort, trente jours. |

---

### `PvpController`

**Dépendances** : `PvpProfileService`, `PvpLeaderboardService`, `CharacterSeoService`

| Méthode | Route | Description |
|---|---|---|
| `show(string $realm, string $name)` | `GET /api/character/{realm}/{name}/pvp` | PvP du personnage, `{pvp: null}` sans données. Une erreur de l'API rend aussi `null` : l'onglet ne doit jamais casser la fiche. |
| `leaderboard(Request $request, ?string $bracket)` | `GET /classements-pvp/{bracket?}` | Page Inertia `PvpLeaderboardPage` : classement paginé, brackets disponibles, recherche. |

---

### `CharacterTaskController`

CRUD des tâches personnalisées (quotidiennes, hebdomadaires, mensuelles) associées aux personnages.

**Dépendance** : `CharacterTaskService`

| Méthode | Route | Description |
|---|---|---|
| `index()` | `GET /api/character-tasks` | Liste toutes les tâches de l'utilisateur connecté. |
| `store(Request)` | `POST /api/character-tasks` | Crée une tâche. Champs : `realm_slug`, `character_name`, `name`, `reset_type`. |
| `update(int $id)` | `PUT /api/character-tasks/{id}` | Bascule l'état complété/non complété. |
| `destroy(int $id)` | `DELETE /api/character-tasks/{id}` | Supprime une tâche. |

---

### `DatabaseController`

Les pages publiques de la base de données, en Inertia, alimentées par `DatabaseQueryService`.

| Méthode | Route | Composant |
|---|---|---|
| `index()` | `GET /base-de-donnees` | `DatabaseIndexPage` |
| `mounts(?string $category)` | `GET /base-de-donnees/montures/{category?}` | `DatabaseMountsPage` |
| `achievements(Request, ?string $expansion)` | `GET /base-de-donnees/hauts-faits/{expansion?}` | `DatabaseAchievementsPage` |
| `quests(Request, ?string $expansion)` | `GET /base-de-donnees/quetes/{expansion?}` | `DatabaseQuestsPage` |
| `pets(?string $category)` | `GET /base-de-donnees/mascottes/{category?}` | `DatabasePetsPage` |
| `decors(?string $category)` | `GET /base-de-donnees/decorations/{category?}` | `DatabaseDecorsPage` |
| `appearances(Request, ?string $slot)` | `GET /base-de-donnees/garde-robe/{slot?}` | `DatabaseTransmogPage` |
| `professions(Request, ?string $profession)` | `GET /base-de-donnees/professions/{profession?}` | `DatabaseProfessionsPage` |
| `sitemap()` | `GET /sitemap-database.xml` | Sitemap XML des pages de la base. |

Les pages paginées lisent `?page=` et `?search=`. Toutes partagent les props de la barre latérale, `counts` et `subCategories`, passées en closures : un rechargement partiel d'Inertia (changement de page, recherche) ne les recalcule pas. Elles sont en cache une heure, voir `DatabaseQueryService`.

---

### `SeoController`

Les pages de contenu et les fichiers destinés aux moteurs de recherche.

**Dépendance** : `CharacterSeoService`

| Méthode | Route | Description |
|---|---|---|
| `home()` | `GET /` | Page `HomePage`. |
| `faqPage()`, `cguPage()`, `privacyPage()`, `addonsPage()` | `GET /faq`, `/cgu`, `/privacy`, `/addons` | Pages statiques, chacune avec ses métadonnées. La FAQ reçoit en plus `counts`, les compteurs de `DatabaseQueryService::cachedCounts()` que servent aussi l'accueil et la base, et `scoreDimensions`, les clés de `ScoreWeights::WEIGHTS` dans leur ordre : ses chiffres et ses dimensions du score ne s'écrivent nulle part en dur. |
| `aboutPage()` | `GET /a-propos`, `/en/about` | Page À propos. Elle reçoit `lastImport`, la fin du dernier import abouti (`LastSuccessfulImport::latest()`) en ISO 8601, ou `null` tant qu'aucun import n'a abouti, et `scoreWeights`, la liste `{dimension, weight}` lue dans `ScoreWeights::WEIGHTS` dans son ordre. |
| `notFound(Request)` | `GET /{any}` | La route catch-all : page `NotFoundPage` en 404. |
| `sitemap()`, `sitemapPages()` | `GET /sitemap.xml`, `/sitemap-pages.xml` | Index des sitemaps, et sitemap des pages statiques. |
| `robots()` | `GET /robots.txt` | Le `robots.txt`. Il n'interdit rien de ce qui porte un `noindex` (fiches personnage, hub du compte), sans quoi le robot ne lirait jamais la balise. |

---

### `DocsController`

Sert cette documentation même, par docsify : `index()` rend sur `/docs` la vue qui charge docsify, `file(string $path)` rend sur `/docs/{path}` une page Markdown de `documentation/`. **En local uniquement** : les routes ne sont déclarées que si l'application tourne en local, et chaque méthode refait la vérification par `abort_unless(app()->isLocal(), 404)`. Un chemin qui contient `..` ou qui ne finit pas par `.md` rend un 404.

C'est ce qui explique que `documentation/` reste en français seul : elle n'est servie à personne d'autre qu'au développeur qui fait tourner le projet.

---

## Controllers d'administration (`app/Http/Controllers/Admin/`)

Le panneau est découpé en neuf sous-pages Inertia, une par domaine. Chaque contrôleur a une méthode `page()` qui rend son composant, et l'historique en a deux de plus, pour le détail et la comparaison, sans garde interne : le groupe de routes porte `throttle:admin` et le middleware `admin`, qui redirige vers l'accueil un visiteur non administrateur.

Le panneau a son propre limiteur, `admin`, à 180 requêtes par minute et par session, là où le reste du site connecté s'en tient à 30. Le suivi d'un import interroge le serveur chaque seconde : sous le limiteur commun, trente secondes de suivi épuisaient le budget de la session et fermaient tout le panneau en 429. Le plafond couvre une minute de suivi, un second onglet et la navigation. Pages et endpoints du panneau partagent ce même compteur.

| Contrôleur | Route | Composant | Contenu |
|---|---|---|---|
| `DashboardController` | `GET /admin` | `AdminDashboardPage` | Tableau de bord. Passe `pendingTaxonomy`, le nombre d'entrées de collection restant à arbitrer, et `buildStatus` **en prop différée** — la comparaison des builds coûte jusqu'à deux requêtes sortantes, et un amont lent doit retarder un bandeau, jamais le panneau. |
| `ReturnsController` | `GET /admin/returns` | `AdminReturnsPage` | Retours des joueurs. Passe `returns`, le rapport de `ReturnsReport` sur douze mois, ou `{ state: 'empty' }` tant qu'aucune visite n'est enregistrée. Une requête en échec (`QueryException`) est journalisée au niveau `error` et rend `{ state: 'unavailable' }` au lieu d'une 500 ; toute autre exception remonte. |
| `ImportsController` | `GET /admin/imports` | `AdminImportsPage` | Lancement et suivi des imports. Passe `entities`, l'inventaire des sept entités de catalogue. |
| `ReferenceController` | `GET /admin/reference` | `AdminReferencePage` | Socle de référence et fichiers téléchargés. |
| `HealthController` | `GET /admin/health` | `AdminHealthPage` | Diagnostic de l'application. Passe `health`, le rapport de `HealthReport` : services, quota Blizzard, queue et jobs échoués, volumétries, erreurs récentes. Chaque section porte son statut, et une section qu'on n'a pas pu mesurer rend `unavailable` au lieu de faire tomber la page. |
| `HealthController::queue()` | `GET /api/admin/health/queue` | — (JSON) | La section Queue seule, remesurée par le suivi en direct de l'onglet Santé sans refaire les volumétries ni les sondes. Rend le tableau de `HealthReport::queue()`, sous la même garde que la page : jobs pris (`running`) et en attente (`waiting`) avec leur libellé, leur compte et leur date, compteurs et jobs échoués. Une queue Redis injoignable rend `unavailable` et non une 500. Seule l'étiquette publique d'un job est lue, jamais sa charge utile. Un appel sans session admin reçoit un 403 JSON. |
| `HistoryController` | `GET /admin/history` | `AdminHistoryPage` | Historique des imports, 25 par page (`?page=`). Passe `history` : les entrées, la page courante et le nombre de pages. |
| `HistoryController::entry()` | `GET /admin/history/{jobId}` | `AdminHistoryEntryPage` | Rapport d'un import, chaque entité située face au précédent import qui l'a mesurée, et son journal tant qu'il vit. 404 si l'import est inconnu. |
| `HistoryController::compare()` | `GET /admin/history/compare?first=&second=` | `AdminHistoryComparePage` | Comparaison de deux imports différents, du plus ancien au plus récent. Déclarée avant la route à paramètre. |
| `TaxonomyController` | `GET /admin/taxonomy` | `AdminTaxonomyPage` | Entrées de collection à arbitrer ou déjà rangées, et leur rangement. Accepte `?entity=`, `?search=` et `?mode=` (`pending` par défaut, `curated` pour les entrées déjà rangées ; une valeur inconnue retombe sur `pending`), et sert une tranche de 50 entrées. Les deux modes servent `counts` (en attente et au catalogue) et `curatedCounts` (rangées), par collection. En mode `curated`, `?category=` filtre sur une catégorie exacte, `__none__` visant les entrées rangées nulle part, et la page sert `category` (le filtre actif) et `categories` (les catégories avec leur effectif). En mode `pending`, `suggestions` liste les catégories que les étiquettes du socle proposent aux entrées en attente, avec leur effectif — vide hors décorations. |
| `ExpansionsController` | `GET /admin/expansions` | `AdminExpansionsPage` | Rapport des extensions et reclassement. Passe le dernier rapport (`report`, `null` s'il n'y en a pas), ses tuiles (`totals`) et la vue demandée par `?view=` : `summary` par défaut, dont `?type=` choisit le tableau par extension, `changes`, filtrée par `?type=`, `?nature=`, `?from=`, `?to=` et `?page=`, `disagreements`, filtrée par `?type=` et `?page=`, `draenor-legion`, dont `?scope=` vaut `different` par défaut ou `all`, `sample`, dont `?type=` choisit le type affiché, ou `search`, l'onglet de recherche. Seule la vue demandée est lue ; les autres valent `null`. `sample` ne porte jamais l'extension actuelle de ses éléments. `from` accepte `none` (sans extension) et les valeurs invalides que le rapport contient. Une valeur inconnue est ignorée, une page au-delà de la dernière rend la dernière. `originSearch` n'est passée que pour `search` : le texte, le type et la page que porte l'adresse, sans les résultats, que l'onglet demande à l'API. `reclassification` n'est calculée que pour `summary`, avec ou sans rapport : `refusal` (`reason` et `file`, ou `null`), `importRunning`, `latest` (le dernier reclassement, ou `null`), `canUndo` et `reportStale`, vrai si un reclassement ou une annulation a changé le catalogue depuis le rapport. |
| `ExpansionsController::produce()` | `POST /api/admin/expansion-reports` | JSON | Produit un rapport et rend son `id` en 201. Rend 409 si un import tourne, et 422 avec `file` si un fichier de preuves est absent ou illisible, journalisé au niveau `error`. |
| `ExpansionReclassificationsController::apply()` | `POST /api/admin/expansion-reclassifications` | JSON | Applique le reclassement. Rend `id` et `elements` en 201, ou `id` nul et `elements` à 0 en 200 si rien ne change. Un refus rend `reason` et `message` : 409 pour `import_running` et `busy`, 422 pour `report_missing`, `report_outdated` et `evidence_unreadable`, ce dernier avec `file` et journalisé au niveau `error`. |
| `ExpansionReclassificationsController::undo()` | `POST /api/admin/expansion-reclassifications/{id}/undo` | JSON | Annule ce reclassement. Rend `id` et `elements`, le nombre d'éléments rendus à leur état d'avant. Un refus rend `reason` et `message` en 409 : `import_running`, `busy`, ou `not_undoable` si ce n'est pas le dernier reclassement ou s'il est déjà annulé. |
| `ExpansionOriginsController::search()` | `GET /api/admin/expansion-origins` | JSON | Cherche une quête, un haut fait ou une recette actifs par `?search=`, filtrés par `?type=`, 50 par `?page=`. Rend `items`, `total`, `page`, `pageCount` et `perPage`. Chaque élément porte l'extension affichée par le site et son `origin`, `null` tant que la règle ne l'a pas classé. Un texte vide rend une liste vide, un type inconnu vaut les trois. |
| `ToolsController` | `GET /admin/tools` | `AdminToolsPage` | Caches, maintenance, annonces Discord. |

Le trait `ReadsAddressParameters` lit un paramètre de l'adresse pour les deux contrôleurs des extensions : une valeur donnée sous forme de liste est ignorée.

Ces routes se déclarent avant la route catch-all de `routes/web.php`, qui avalerait sinon toute route de premier niveau.

`ReferenceController::page()` passe trois props : `tables`, l'état des tables du socle ; `store`, le contenu du magasin des fichiers téléchargés avec ses totaux et les entrées d'inventaire sans fichier ; et `liveBuild`, le build que wago sert, ou `null` s'il n'a pas pu être lu.

**Aucun chemin de fichier ne vient de la requête.** `purgeReference()` liste d'abord ce que le disque porte réellement, et confronte chaque nom reçu à cette liste. La règle passe par `Rule::in()` avec un tableau et non par la forme `in:a,b,c` : un nom de fichier orphelin est arbitraire et peut contenir une virgule, que la forme en chaîne couperait silencieusement.


---

## Middleware (`app/Http/Middleware/`)

### `EnsureIsAdmin`

Alias `admin`. Demande `CurrentPlayer::isAdmin()` : le drapeau `is_admin` que le callback OAuth pose en session, valable seulement pour un joueur identifié. Au refus, la réponse dépend de ce que la requête attend : un 403 JSON pour un appel XHR, une redirection vers l'accueil pour une visite de page, avec le message flash d'erreur `REFUSAL_MESSAGE` que l'accueil affiche en toast. Utilisé sur les routes `/api/admin/*` et sur les huit pages `/admin`.

### `EnsureOwnsCharacter`

Alias `character.owner`, sur les trois endpoints JSON de la fiche personnage (`/api/character/{realm}/{name}`, `/talents` et `/pvp`). Il lit `realm` et `name` dans la route et demande `CharacterSheetGate` : 401 pour un visiteur, 403 pour un joueur dont le compte ne porte pas ce personnage, sans appel à Blizzard.

### `RestoreRememberedLogin`

Dans les groupes `web` et `api`, juste après l'ouverture de la session et avant `RecordVisitDay`. Une session sans identité y retrouve le joueur que l'appareil a mémorisé, sans droits d'administration ; un cookie qui n'identifie personne est oublié, voir [Connexion mémorisée](12-joueur-connu.md#connexion-mémorisée).

### `RecordVisitDay`

Dans le groupe `web`, avant `HandleInertiaRequests`. Confie chaque requête `GET` à `VisitDayRecorder`, qui compte un jour de visite par joueur identifié et par jour de Paris, voir [Jour de visite](12-joueur-connu.md#jour-de-visite). Absent du groupe `api` : un appel XHR n'est pas une visite.

### `HandleInertiaRequests`

Middleware d'Inertia, ajouté au groupe `web`. Il fixe la vue Blade racine (`app`) et partage avec toutes les pages le choix de thème validé (`theme`, voir [Thème](#thème-apphttptheme)), la langue de la page et ses URL dans les deux langues (`locale`, `alternateUrls`, voir [Langues](#langues-apphttplocalization)), l'annonce du dernier reclassement (`expansionNotice`, l'identifiant du reclassement ou `null`, toujours `null` sous `/admin`, voir `ReclassificationAnnouncement` dans [Services applicatifs](02-application-services.md)), l'état d'authentification et les messages flash, voir [Authentification](#authentification). Les props sont des closures, évaluées seulement si la page les lit. C'est l'une des frontières de `mixed-boundaries.txt` : il surcharge `share()`, dont le contrat d'Inertia ne type pas les props par défaut.

### `SetLocale`

Placé en tête des groupes `web` et `api`. Il lit la langue de la page dans son URL (`AppLocale::fromPath()`) ; une URL d'API n'en portant pas, il la lit alors dans l'en-tête `X-App-Locale` (`AppLocale::fromHeader()`), que le front pose sur chaque appel, le français à défaut, et l'applique à Laravel par `App::setLocale()`, avant tout le reste : les traductions, les props partagées et l'attribut `lang` de `<html>` en dépendent. Voir [Langues](#langues-apphttplocalization).

### `SecurityHeaders`

Ajoute les en-têtes de sécurité HTTP à chaque réponse :

| En-tête | Valeur |
|---|---|
| `X-Frame-Options` | `SAMEORIGIN` |
| `X-Content-Type-Options` | `nosniff` |
| `Referrer-Policy` | `strict-origin-when-cross-origin` |
| `Permissions-Policy` | Restreint les fonctionnalités du navigateur |
| `Strict-Transport-Security` | Uniquement en production (HSTS) |
| `Content-Security-Policy` | Uniquement en production |

La politique n'autorise aucun script inline, à une exception près : le script de démarrage du thème, admis par son empreinte `sha256` que fournit `ThemeBootScript::cspSource()`. Modifier `resources/js/themeBoot.js` met l'empreinte à jour d'elle-même, puisqu'elle est calculée sur le texte servi. Elle interdit aussi les plugins (`object-src 'none'`) et toute balise `<base>` qui pointerait hors du site (`base-uri 'self'`).

### `RedirectTrailingSlash`

Middleware global, placé après la confiance accordée au proxy et après `SecurityHeaders`. Une requête `GET` ou `HEAD` dont le chemin finit par une barre oblique (`/faq/`, `/en/`) est redirigée en 301 vers la même adresse sans elle, query string comprise : sans cela Laravel servait la même page sous deux adresses. La racine `/` n'est pas touchée, ni les chemins sous `/api/` et `/docs/`, qui gardent leur propre routage. La redirection est absolue, construite sur le schéma et l'hôte de la requête : derrière Traefik, elle garde le `https` du visiteur, et un chemin comme `//autre-site/` reste sur le site. Les autres méthodes passent sans redirection, un 301 changeant un `POST` en `GET`.

Sous FrankenPHP, rien en amont ne retire la barre oblique : c'est ce middleware qui le fait. Le client de test de Laravel la retire de l'URI avant d'envoyer la requête, si bien que les tests passent la requête directement au noyau HTTP.

## Langues (`app/Http/Localization/`)

Le site existe en français et en anglais. Le français garde ses URL historiques, sans préfixe ; l'anglais vit sous `/en`, avec des chemins traduits (`/en/database/mounts`). L'administration, `/docs` et `/ui` n'existent qu'en français : une URL comme `/en/admin` tombe dans la catch-all et rend la 404, en anglais.

Les textes traduits sont dans `lang/fr.json` et `lang/en.json`, à clés anglaises sémantiques (`database.mounts.title`), lus par Laravel (`__()`) comme par le front (`laravel-vue-i18n`). Un test échoue dès qu'une clé manque dans l'une des deux langues.

### `AppLocale`

Énumération des deux langues. `fromPath()` rend l'anglais quand le premier segment du chemin vaut `en`, le français sinon ; `fromHeader()` lit l'en-tête d'un appel d'API ; `other()` désigne l'autre langue.

`blizzardLocale()` donne la langue des appels à l'API Blizzard (`fr_FR`, `en_US`) : `BlizzardApiClient` interroge Blizzard dans la langue de la requête, sauf locale explicite, comme celle des importers. Les caches qui gardent des noms renvoyés par Blizzard (journal des raids, arbres de talents, profil et paliers JcJ, donjons de la saison, noms des classes et spécialisations) sont clés par langue avec `scopedCacheKey()`. `pick(français, anglais)` rend le nom d'une entrée du catalogue dans la langue de la page, le français à défaut : les agrégateurs de la fiche s'en servent.

### `LocalizedRouteTable` et `LocalizedRoutePattern`

La table des chemins traduits des pages publiques, chargée depuis `resources/js/i18n/localizedRoutes.json`, que le front lit aussi. `routes/web.php` déclare chaque page publique une fois par langue à partir de cette table. `alternate()` rend la même page dans l'autre langue : il reconnaît le chemin concret, puis le reconstruit avec les mêmes valeurs de paramètres. Il ne traduit que les segments fixes, donc un royaume ou un personnage nommé comme un segment traduit reste intact. Un chemin hors de la table n'a pas d'alternative (`null`). La table est validée à la construction : chaque route a ses deux chemins, l'anglais commence par `/en` et le français non, et les deux déclarent les mêmes paramètres. Sinon, elle lève `InvalidLocalizedRouteTable`. Une route inconnue demandée à `path()` lève `UnknownLocalizedRoute`.

`LocalizedRoutePattern` porte un chemin à la syntaxe de Laravel (`/a/{b}/{c?}`), le reconnaît dans un chemin concret (`match()`) et le reconstruit à partir des valeurs (`build()`), une valeur vide omettant un paramètre facultatif.

`HandleInertiaRequests` partage `locale` et `alternateUrls`, c'est-à-dire l'URL absolue de la page dans chaque langue, query string comprise, ou `null` pour une page qui n'existe que dans une langue.

### `LocalizedUrls`

Adresses absolues d'une page publique à partir de son chemin français, le chemin de référence. `absolute()` la rend dans une langue donnée, `current()` dans celle de la requête : c'est ainsi que `CharacterSeoService` construit les URL canoniques et `og:url`, qui pointent vers la page dans sa propre langue. `sitemapEntries()` rend une entrée de sitemap par langue, chacune portant les alternatives `fr`, `en` et `x-default` (le français) : les sitemaps des pages et de la base listent ainsi chaque page en français, suivie de sa version anglaise. Les balises `hreflang` des pages HTML sont posées par `app.blade.php` à partir de `alternateUrls`, sans query string.

### `LocaleSuggestion`

`LocaleSuggestion::for()` donne la langue à proposer dans le bandeau de suggestion, partagée sous `localeSuggestion`. La langue préférée du navigateur (`Accept-Language`) se ramène au français si elle commence par `fr`, à l'anglais sinon : un navigateur allemand se voit proposer l'anglais. La suggestion n'existe que si cette langue diffère de celle de la page. Rien n'est proposé à un client sans `Accept-Language`, comme les robots d'indexation, ni à un visiteur qui a déjà choisi : le cookie `wowplanet-locale` (`AppLocale::COOKIE`), écrit en clair par le navigateur au clic sur le sélecteur ou sur le bandeau, est exclu du chiffrement comme celui du thème. Le site ne redirige jamais selon la langue du navigateur.

## Thème (`app/Http/Theme/`)

Le thème est appliqué avant le premier rendu, sans flash, en SSR comme sans. Le choix du visiteur, `system`, `dark` ou `light`, vit dans le cookie `wowplanet-theme`, écrit par le navigateur et exclu du chiffrement des cookies (`bootstrap/app.php`), puisque le script de démarrage doit le relire.

### `CharacterSheetSection`, `CharacterSheetView` et `UnknownCharacterSheetSegment`

La fiche a quatre sections : l'Aperçu, à l'URL de base, puis trois sections à segment. `CharacterSheetSection` les énumère (`progression`, `endgame`, `collections`) et donne pour chacune ses sous-onglets, dans l'ordre de la fiche : quêtes, hauts-faits, réputations et métiers ; Mythique+, raids, PvP et équipement ; montures, mascottes, décorations et garde-robe. Les slugs sont en français, comme `/base-de-donnees`.

`CharacterSheetView::fromSegments($section, $sub)` valide les deux segments facultatifs qui suivent le nom du personnage. Sans segment, c'est l'Aperçu ; une section seule ouvre son premier sous-onglet, sans redirection ; tout segment inconnu, ou un sous-onglet sans section, lève `UnknownCharacterSheetSegment`, que `CharacterController::page()` traduit en 404.

### `ThemeChoice`

Énumération des trois choix. `fromRequest()` relit le cookie et rend `System` pour toute valeur absente ou inconnue : la valeur, écrite côté client, n'est jamais utilisée sans être validée. `rendersDark()` n'est vrai que pour `Dark`, le seul cas où le serveur peut poser seul la classe `.dark` sur `<html>` ; pour `System`, il ne connaît pas la préférence du système.

### `ThemeBootScript`

Lit `resources/js/themeBoot.js`, que `app.blade.php` inline en tête de `<head>`, avant toute feuille de style. Ce script pose la classe d'après le cookie, à défaut d'après l'ancien `localStorage`, à défaut d'après `prefers-color-scheme`. `cspSource()` rend son empreinte pour la politique de sécurité du contenu. Une source illisible lève une `UnexpectedValueException`.
