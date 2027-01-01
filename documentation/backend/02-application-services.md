# Services de la couche Application

Les services orchestrent la logique métier : ils appellent l'API Blizzard, agrègent les données et renvoient des résultats structurés. Ils n'ont pas accès direct à `Request` ni à la couche Http.

---

## `AccountScoreService`

Calcule et met en cache le score de compte multi-personnages d'un utilisateur connecté.

**Constantes**

| Constante | Valeur | Description |
|---|---|---|
| `BATCH_SIZE` | `1` | Nombre de personnages traités par batch |
| `CACHE_TTL` | `86400` | Durée de cache du résultat (24 h) |
| `PROGRESS_TTL` | `3600` | Durée de cache de la progression en cours (1 h) |
| `RESULT_SHAPE` | `r2` | Forme du résultat en cache, dans la clé avec la version de la formule : un résultat d'une forme antérieure n'est jamais relu |

**Dépendances injectées** : `CharacterProfileService`, `UserCharacterService`, `ScoreCalculator`, `CurrentPlayer`

Le résultat et la progression sont rangés par joueur, pas par session : un second appareil retrouve le score déjà calculé, et la suppression des données sait où les effacer. Les clés viennent de [`PlayerCacheKeys`](12-joueur-connu.md#les-clés-de-cache--playercachekeys).

**Méthodes**

| Méthode | Retour | Description |
|---|---|---|
| `getOrCompute()` | `array{status, data?, progress?}` | Retourne le score depuis le cache ou le recalcule. `status` peut être `ready`, `computing` ou `unauthenticated` ; `data` est un `AccountScoreResult` avec son `score`, et la liste `characters` des personnages chargés avec leur faction. |
| `invalidate()` | `void` | Supprime le cache du score pour l'utilisateur courant. |

---

## `AdminService`

Pilote les opérations d'administration : imports et synchronisation du socle, purge du magasin de référence, caches, maintenance, Discord. Les deux seules commandes qu'il sait lancer sont `app:wow-data-import` et `app:wow-reference-sync`, toujours par un `RunImportJob` sur la queue `imports`.

**Méthodes**

| Méthode | Description |
|---|---|
| `startImport` | Met un import en file et rend son `jobId` : tout ou une sélection d'étapes, incrémental ou forcé. Le verrou « un import à la fois » est pris ici, au clic, et non quand le worker prend le job : entre les deux, un second onglet aurait le temps d'en lancer un autre. Lève `ImportAlreadyRunningException`. |
| `startReferenceSync` | Met une synchronisation du socle en file, toutes tables ou une seule. Elle prend le même verrou qu'un import : un socle qui change sous un import produirait des résultats incohérents. |
| `steerImport` | Pose un ordre — pause ou abandon — que le job lit à la frontière de tranche suivante. Rien n'est interrompu de l'extérieur, et c'est ce qui garantit qu'un abandon ne tombe jamais au milieu d'une écriture. |
| `resumeImport` | Lève l'ordre de pause : le job repart de lui-même. |
| `getImportJobStatus` | L'avancement d'un import, plus les lignes de journal apparues depuis le curseur annoncé par le panneau, pour ne pas retélécharger tout le journal à chaque seconde. |
| `currentImportJobId` | L'import en cours, que le panneau l'ait lancé ou non. |
| `purgeReferenceFiles` | Retire des fichiers du magasin de référence. Refusée pendant un import, qui lirait le magasin au moment même où la purge le balaie. |
| `clearCaches` | Vide les caches applicatifs. |
| `toggleMaintenance`, `isInMaintenance` | Mode maintenance. |
| `sendDiscordEmbed` | Envoie un embed sur le webhook Discord configuré. |

L'auteur d'une action (`$actor`) la suit : il part avec le job au lancement d'un import, qui l'inscrit dans l'historique comme déclencheur, et il est consigné par `AdminAudit` pour le pilotage et la purge. Le détail du pilotage d'un import est dans [Orchestration de l'import](11-import.md).

---

## `CharacterFavoriteService`

Les personnages favoris d'un utilisateur, rangés par `bnet_user_id` dans la table `character_favorites`. Un utilisateur en a au plus trois (`MAX_FAVORITES`) : au-delà, l'ajout lève `FavoriteLimitReachedException`.

| Méthode | Description |
|---|---|
| `getFavoritesForUser` | Les favoris dans leur ordre de rang, puis d'ajout. |
| `addFavorite` | Ajoute un favori en dernière position. Idempotent : un personnage déjà en favori est rendu tel quel, sans compter contre la limite. |
| `removeFavorite` | Retire un favori. Retirer un personnage absent ne fait rien. |

Royaume et nom sont ramenés en minuscules à l'écriture comme à la lecture, pour que `Hyjal/Arthas` et `hyjal/arthas` désignent le même favori.

---

## `CharacterProfileService`

Récupère et assemble le profil complet d'un personnage depuis l'API Blizzard.

Son seul point d'entrée, `getProfile(string $realm, string $name)`, rend un `CharacterProfileDTO` complet, score compris. Le résumé du personnage est lu d'abord, puis les douze endpoints du profil partent en parallèle par le trait `FetchesProfileEndpoints`. Chaque réponse est confiée à l'agrégateur de sa dimension, et le service assemble le tout. Le trajet complet d'une donnée est décrit dans [Agrégateurs](03-aggregators.md).

Chaque endpoint interrogé est lu par son objet de réponse (`Blizzard/Responses/Profile/`, voir [Infrastructure](05-infrastructure.md)) : le service ne manipule aucun tableau brut.

Les noms français des raids du tier courant viennent de `data/wow/journal-instance/{id}`, mis en cache une semaine sous `raid_journal_instance:{id}`. Le cache garde la réponse décodée et non l'objet, pour qu'un changement de classe n'invalide pas son contenu.

---

## `CharacterProfileLookup`

La porte d'entrée de la fiche personnage, par laquelle passent `CharacterController::page()` et `show()`. `find($realm, $name)` construit toujours le profil chez Blizzard : seul le propriétaire ouvre une fiche, et il doit voir un butin à l'instant où il l'obtient. Elle écarte les appels voués à l'échec : un personnage auquel Blizzard a répondu 404 est retenu quinze minutes dans le cache (`character_not_found:{royaume}:{nom}`, en minuscules), pendant lesquelles la fiche lève `CharacterNotFoundException` sans rien demander. Un 429, Blizzard saturé, devient `BlizzardUnavailableException`, avec le délai que Blizzard indique dans `Retry-After` quand il est en secondes, trente secondes sinon ; il n'est pas retenu, la visite suivante redemande. Toute autre erreur, réponse 5xx, 403 ou panne réseau, remonte telle quelle et n'est pas retenue : elle ne dit rien de l'existence du personnage.

## `CharacterSeoService`

Génère les métadonnées SEO et les sitemaps pour les pages personnage et les pages statiques.

**Méthodes**

| Méthode | Paramètres | Retour | Description |
|---|---|---|---|
| `getHomeMeta` | — | `array<string, string\|null>` | Méta pour la page d'accueil. |
| `getStaticPageMeta` | `string $page` | `array<string, string\|null>` | Méta pour une page statique (`faq`, `privacy`, `cgu`). Celle de la FAQ porte le JSON-LD `FAQPage`, dont les réponses reprennent les compteurs de `DatabaseQueryService::cachedCounts()` et le nombre et les noms des dimensions de `ScoreWeights`, comme la page. |
| `buildCharacterMeta` | `CharacterProfileDTO $profile, string $realm, string $name` | `array<string, string\|null>` | Méta OG + Twitter d'un personnage, construites sur le profil déjà chargé par la page : aucun appel à l'API en plus. |
| `buildNotFoundCharacterMeta` | `string $realm, string $name` | `array<string, string\|null>` | Méta de la page d'un personnage introuvable, servie avec le 404. |
| `buildCharacterGateMeta` | `SheetAccess $sheetAccess, string $realm, string $name` | `array<string, string\|null>` | Méta de la page servie à la place d'une fiche à qui n'en est pas propriétaire : ni JSON-LD, ni avatar, ni nom du personnage, que seule l'adresse porte. |

Les méta d'une fiche personnage portent `robots` à `noindex`, trouvée, introuvable ou réservée, en français comme en anglais : une fiche affiche le nom réel d'un joueur sur une centaine de mots de chiffres. Le JSON-LD `ProfilePage` reste.
| `generateSitemapIndex` | — | `string` | Génère le sitemap index XML. |
| `generatePagesSitemap` | — | `string` | Génère le sitemap des pages statiques. |

Chaque page du sitemap des pages porte la date que lui donne `StaticPageDates`. Dans l'index, le sitemap des pages est daté de la plus récente de ces dates, et celui de la base de la fin du dernier import abouti (`LastSuccessfulImport`). Aucun des trois n'émet `priority` ni `changefreq`, que Google ignore, et les sitemaps ne déclarent que les espaces de noms qu'ils utilisent, `sitemap/0.9` et `xhtml` pour les alternatives de langue : la vue `sitemap::sitemap` de Spatie, qui déclare aussi `image`, `video` et `news`, est remplacée par `resources/views/vendor/sitemap/sitemap.blade.php`. Tant qu'aucun import n'a abouti, ni le sitemap des pages ni l'index ne se génèrent : `NoSuccessfulImportException` remonte plutôt qu'une date inventée, et rien n'est mis en cache.

---

## `CharacterTaskService`

Gère les tâches personnalisées associées aux personnages d'un utilisateur (tâches quotidiennes, hebdomadaires, mensuelles).

**Méthodes**

| Méthode | Paramètres | Retour | Description |
|---|---|---|---|
| `getTasksForUser` | `string $bnetUserId` | `Collection<int, CharacterTask>` | Liste toutes les tâches de l'utilisateur. |
| `createTask` | `string $bnetUserId, array $data` | `CharacterTask` | Crée une nouvelle tâche. |
| `toggleTask` | `int $taskId, string $bnetUserId` | `CharacterTask` | Bascule l'état complété/non complété. |
| `deleteTask` | `int $taskId, string $bnetUserId` | `void` | Supprime une tâche (vérifie la propriété). |
| `resetTask` | `int $taskId, string $bnetUserId` | `CharacterTask` | Remet la tâche à l'état non complété. |

---

## `CrossCharacterService`

Orchestre le calcul de progression agrégée sur tous les personnages d'un compte Battle.net. Les données portent des libellés de Blizzard (paliers de réputation, renom) : elles sont lues dans la langue de la page et gardées dans `cross_character_data` par compte et par langue (clé `bnet_user_id`, `locale`). `ComputeCrossCharacterJob` reçoit cette langue et l'applique avant de lire Blizzard.

**Constantes**

| Constante | Valeur |
|---|---|
| `CACHE_TTL_HOURS` | `24` |
| `MAX_RETRIES` | `3` |
| `RETRY_BASE_DELAY_S` | `5` |

**Méthodes publiques**

| Méthode | Retour | Description |
|---|---|---|
| `compute(string $battleTag)` | `array{status, data?, characterCount?, jobId?}` | Déclenche ou retourne le calcul cross-personnage. Si déjà calculé, retourne `ready`. Sinon, dispatche un `ComputeCrossCharacterJob` et retourne `computing` + `jobId`. Le BattleTag, lu en session par le contrôleur, est l'étiquette du calcul dans la page Santé : une chaîne vide lève `MissingBattleTagException` au lieu de mettre en file un calcul anonyme. |
| `getJobStatus` | `array{status}` | Lit l'état d'un job cross-personnage depuis le cache. |
| `getStoredData` | `?array{data, character_count}` | Retourne les données déjà calculées, **telles qu'elles sont stockées** — ancien format compris. |
| `getStoredResult` | `?array{result: CrossCharacterResult, fetchedAt}` | Les mêmes données fraîches (moins de `CACHE_TTL_HOURS`), relues par `CrossCharacterProgress::fromStored()` comme un résultat fusionné, avec l'heure de leur calcul. |
| `invalidate` | `void` | Force le prochain appel à recalculer le compte en vidant `fetched_at` : les données sont gardées, ce que les fiches y ont fusionné reste acquis jusqu'au recalcul. |
| `mergeCurrentCharacter` | `CharacterProfileDTO` | Fusionne les données du personnage courant dans une progression cross-personnage. |
| `fetchAndMergeCharacters` | `list<array<string, scalar\|null>>, CrossCharacterProgress, ?string` | Récupère et fusionne tous les personnages (utilisé depuis le job). Un personnage sans royaume ou sans nom textuel est passé. |

Chaque endpoint d'un personnage est lu par son objet de réponse — `CompletedQuestsResponse`, `CharacterAchievementsResponse`, `CharacterReputationsResponse`, `CharacterProfessionsResponse` — et le tout forme un `FetchedCharacterProgress`. Un 404 ou un endpoint qui échoue après ses quatre tentatives donne une réponse vide : la tolérance aux personnages supprimés ou renommés est fonctionnelle. Un 401, en revanche, arrête tout le calcul par `ExpiredBlizzardTokenException`, sans nouvelle tentative : le jeton a expiré, typiquement sur une relance tardive depuis les jobs échoués, et tous les autres endpoints répondraient de même. Le traiter comme une réponse vide enregistrerait un compte sans progression par-dessus le précédent. Seuls le royaume et le nom des personnages partent dans la file du job.

La colonne `jsonb` `cross_character_data.data` est une frontière : son type, `StoredCrossCharacterData`, est déclaré sur le modèle `CrossCharacterData`. Elle est servie telle quelle au front, et relue par `CrossCharacterProgress::fromStored()` quand il faut y fusionner le personnage consulté.

---

## `DatabaseQueryService`

Les requêtes des pages publiques de la base de données : montures, hauts-faits, quêtes, mascottes, décorations, garde-robe, métiers et recettes. C'est la source des props des pages Inertia servies par `DatabaseController`.

Chaque section rend ses entrées actives (`is_active`), avec la liste de ses sous-catégories et leur compte pour la barre latérale. Selon la section, les sous-catégories sont des catégories de collection, des extensions, des emplacements de garde-robe ou des métiers. Les sections volumineuses — hauts-faits, quêtes, garde-robe, recettes — sont paginées et filtrables par recherche : 50 entrées par page par défaut, jamais plus de 100, quoi que demande la requête. Les petites sections sont servies entières.

`counts()` et `subcategories()` alimentent la barre latérale de toutes les pages de la base ; `subcategories()` rend `null` pour une section inconnue. `cachedCounts()` et `cachedSubcategories()` les gardent une heure en cache (`database_sidebar_counts`, `database_sidebar_subcategories`), car une quinzaine de requêtes d'agrégation à chaque navigation coûterait pour des données qui changent rarement. `forgetSidebar()` oublie les deux clés. L'arbitrage de la taxonomie l'appelle, pour qu'une réaffectation se voie tout de suite, et `ImportPipeline` à la clôture de chaque import, abouti ou annulé : la barre latérale suit le catalogue dès qu'il a changé, au lieu d'attendre l'expiration du cache. Les libellés français des emplacements de garde-robe vivent ici, dans `SLOT_LABELS`.

`achievements()` et `quests()` rendent aussi `expansion_name`, le nom de l'extension demandée, que la page soit vide ou non. `achievements()` ajoute `empty_reason`, la valeur d'`EmptyAchievementsReason` : elle se lit sur l'extension entière, si bien qu'une recherche sans résultat ne la déclenche pas.

---

## `ExpansionLabeler`

Nomme une extension dans la langue de la page. Les extensions gardent leur nom anglais partout ; seul le groupe « Non classé » est traduit (« Uncategorized »). `DatabaseQueryService` s'en sert pour le menu, les sous-titres et le filtre des recettes, `DatabaseSeoService` pour le fil d'Ariane.

---

## `CatalogCategoryLabeler`

Nomme une catégorie importée dans la langue de la page, à partir de la clé que rend `CatalogCategoryLabels`. Une catégorie arrivée dans la taxonomie après la dernière livraison prend le libellé générique « Catégorie non répertoriée » (`seo.database.categories.unknown`) au lieu de son identifiant brut, et un avertissement `Catalog category without a label` part dans le journal avec la collection et la catégorie, pour qu'on lui donne un libellé. Le journal est injecté (`LoggerInterface`). `DatabaseSeoService` s'en sert pour les titles, les `h1`, les descriptions et le fil d'Ariane des sous-pages de collection et de garde-robe.

---

## `DatabaseSeoService`

Calcule les métadonnées SEO pour chaque section de la base de données.

Le tableau de métadonnées porte aussi `heading`, le `h1` de la page : les pages Vue de la base le lisent dans `meta` au lieu de composer leur titre, si bien que le `h1` et le `title` sortent du même endroit. Une sous-page nomme la collection et sa catégorie ou son extension (« Décorations Battle for Azeroth »), la page principale garde le libellé de la section, et deux pages du sitemap ne partagent jamais le même `h1`.

**Méthodes**

| Méthode | Paramètres | Retour |
|---|---|---|
| `getIndexMeta` | — | `array<string, string\|null>` |
| `getMountsMeta` | `?string $categorySlug` | `?array<string, string\|null>` |
| `getAchievementsMeta` | `?string $expansionSlug` | `?array<string, string\|null>` |
| `getQuestsMeta` | `?string $expansionSlug` | `?array<string, string\|null>` |
| `getPetsMeta` | `?string $categorySlug` | `?array<string, string\|null>` |
| `getDecorsMeta` | `?string $categorySlug` | `?array<string, string\|null>` |
| `getAppearancesMeta` | `?string $slotSlug` | `?array<string, string\|null>` |
| `getProfessionsMeta` | `?string $professionSlug` | `?array<string, string\|null>` |
| `getSitemapUrls` | — | `list<string>` |
| `generateSitemap` | — | `string` (XML) |

Une liste filtrée de la base (catégorie, emplacement, extension, métier) de moins de `ListingIndexability::MINIMUM_ITEMS` éléments porte `robots` à `noindex` et sort du sitemap, en français comme en anglais. Les pages de section et l'accueil de la base restent indexables quelle que soit leur taille.

Chaque page de liste porte dans `meta.introduction` sa phrase d'ouverture, composée par `ListingIntroduction` à partir des compteurs que la méta calcule déjà. Pour les montures, les mascottes et les décorations, une requête groupée sur `source` compte les objets de la liste par source ; une catégorie qui est une extension (`CatalogCategoryLabels::isExpansion()`) se dit « de Legion », un thème « de la catégorie Durée limitée ». Les listes en `noindex` gardent leur introduction : elle sert le lecteur autant que le moteur, et une liste qui franchit le seuil après un import n'a rien à changer. L'accueil de la base n'en porte pas (`null`), ce n'est pas une liste.

Les quêtes et les hauts-faits « non classés » ont leurs propres textes (`seo.database.{quests,achievements}.unclassified`), accordés au singulier pour un seul élément : ceux des extensions, écrits autour d'un nom, donneraient « Quêtes Non classé ». Une extension sans aucun haut-fait n'a pas d'introduction, la page explique elle-même pourquoi elle est vide.

Toutes les URL du sitemap de la base portent pour `lastmod` la fin du dernier import abouti (`LastSuccessfulImport::latestOrFail()`), et non la date de génération du fichier : c'est l'import qui change les données de ces pages. Sans import abouti, la génération lève `NoSuccessfulImportException`. Le fichier est gardé une journée en cache (`sitemap_database_xml`) : un import qui aboutit se lit donc dans le sitemap au plus tard le lendemain.

---

## `StaticPageDates`

La date de dernière modification des pages hors base, telle que le sitemap des pages l'annonce : une date qui ne bouge que quand la page change, et donc stable d'une génération du fichier à l'autre. `lastModified()` rend ces dates par chemin français, dans l'ordre du sitemap ; `latest()` rend la plus récente, qui date le sitemap des pages dans l'index.

L'accueil et la FAQ affichent les compteurs du catalogue, la page À propos la date du dernier import : elles sont datées du dernier import abouti, et sans import abouti `lastModified()` lève `NoSuccessfulImportException`. Les pages rédigées (confidentialité, CGU, addons) portent la date de leur dernière révision, déclarée dans `PAGES` : elle se reporte à la main quand leur texte change. Les classements PvP sont servis en direct par Blizzard : ils sont datés du début du jour, lu sur l'horloge injectée (`Psr\Clock\ClockInterface`, liée par `AppServiceProvider` à la fabrique par défaut de Carbon, ce qui laisse `travelTo()` la piloter en test). Une page ajoutée au sitemap des pages s'ajoute dans `PAGES`.

---

## Indexation (`app/Application/Seo/`)

### `RobotsDirective`

Contenu de la balise `<meta name="robots">` d'une page. Une page le déclare dans ses props sous `meta.robots`, et `app.blade.php` le rend dans le HTML serveur ; une page qui ne déclare rien vaut `Indexable` (`max-image-preview:large`). `NoIndex` (`noindex`) garde la page explorable mais hors de l'index.

### `ListingIndexability`

Règle pure qui dit si une liste de la base mérite l'index : à partir de `MINIMUM_ITEMS` (5) éléments, en dessous la page n'a pas de contenu propre. `isIndexable()` sert au tri du sitemap, `robotsFor()` à la méta de la page, de sorte que les deux ne se contredisent jamais. Un nombre d'éléments négatif lève une `InvalidArgumentException`.

### `ListingIntroduction`, `ListingFacts`, `ListingCollection` et `ListingScope`

La phrase d'ouverture d'une liste de la base, écrite à partir de ses chiffres : « 210 décorations de Battle for Azeroth, surtout obtenues auprès de vendeurs et par des hauts-faits. » `ListingFacts` porte ce que la phrase dit, déjà compté : la collection (`ListingCollection`), la part qu'en liste la page (`ListingScope` : la section entière, une extension, une catégorie, un emplacement ou un métier), son libellé déjà traduit, le nombre d'objets et le nombre d'objets par source. Elle ne se construit que par `section()` ou `scoped()`, qui refusent par `InvalidArgumentException` un nombre négatif, un libellé vide et une découpe que les pages de la collection n'offrent pas (`ListingCollection::scopes()`).

`compose()` est une fonction pure du traducteur injecté : la tournure de la liste vient de `database.intro.<collection>.<découpe>`, le nombre s'écrit à la manière de la langue de la page, et les façons d'obtenir que retient `ObtainingSources::main()` s'enchaînent par `database.intro.sources.two` ou `.three`. Sans façon d'obtenir connue, la phrase s'arrête avant les sources (`database.intro.without_sources`). Les quêtes, les hauts-faits, la garde-robe et les métiers n'ont pas de source : leur introduction se distingue par l'extension, l'emplacement ou le métier. Une clé qui désigne un groupe de lignes plutôt qu'une phrase lève `UnexpectedValueException`.

---

## `StructuredData` (`app/Application/Seo/`)

Les blocs JSON-LD de l'accueil, des pages statiques et des fiches personnage, construits par des fonctions pures : `CharacterSeoService` leur passe l'adresse du site, la langue de la page et ses textes, puis publie le résultat dans `meta.jsonLd`. Les formes sont déclarées par des alias `@phpstan-type` sur la classe.

L'accueil publie un seul graphe (`homeGraph()`) où `Organization`, `WebSite` et `WebApplication` sont reliés par leur `@id` : le site et l'application désignent l'organisation comme éditeur. Ces identifiants sont fixes, ancrés sur la racine du site quelle que soit la langue : `organizationId()` rend `<APP_URL>/#organization`, `websiteId()` rend `<APP_URL>/#website`. Une page qui veut se rattacher à l'éditeur ou au site passe par ces deux méthodes plutôt que de réécrire l'adresse. Une adresse de site relative ou terminée par une barre oblique lève `InvalidArgumentException`.

`/addons` et `/classements-pvp` publient une `WebPage` (`webPage()`), identifiée par son URL canonique suivie de `#webpage`, nommée par le title réellement rendu, et rattachée au `WebSite`. Son fil d'Ariane (`breadcrumb()`, numéroté à partir de 1, jamais vide) part de l'accueil dans la langue de la page et finit sur le libellé de la page dans la navigation (`nav.addons`, `nav.pvp`). `/a-propos` publie une `AboutPage` (`aboutPage()`), construite comme cette `WebPage` avec le même fil d'Ariane (`nav.about`), et dont `about` désigne l'`Organization` de l'accueil par `organizationId()`. La fiche personnage garde sa `ProfilePage` (`profilePage()`), rattachée elle aussi au `WebSite`, avec un fil d'Ariane de l'accueil au personnage.

Aucune propriété non confirmée n'est publiée : ni `logo`, ni `sameAs`, ni `SearchAction`. `encode()` sérialise sans échapper les barres obliques ni les accents, mais échappe `<` et `>`, ce qui empêche un nom de fermer la balise `<script>` qui porte le bloc.

---

## `UserCharacterService`

Dit si la session est identifiée et récupère la liste des personnages du compte, l'un et l'autre par `CurrentPlayer`.

**Méthodes**

| Méthode | Retour | Description |
|---|---|---|
| `isAuthenticated()` | `bool` | Vérifie que la session nomme un joueur connu. |
| `getUserCharacters()` | `list<AccountCharacter>` | Retourne la liste des personnages avec avatars, classe, race, faction. Sans jeton valide, rend la liste enregistrée au dernier passage par Battle.net, sans avatars (`avatarUrl` vide), les classes et les races nommées par `PlayableNameService`. |
| `getUserCharactersWithoutAvatars()` | `list<AccountCharacter>` | La même liste en un seul appel, ou aucun sans jeton valide, sans l'avatar qui en coûte un par personnage (`avatarUrl` vide). |
| `getClassIcons()` | `array<int, string>` | Icône de chacune des treize classes, par identifiant. |

---

## `PlayableNameService`

Traduit en français une classe et une spécialisation désignées par leur nom anglais : « Chevalier de la mort · Sang ».

Le besoin vient des classements JcJ. Blizzard y nomme les brackets par spécialisation avec un slug anglais (`shuffle-deathknight-blood`) et n'expose aucun identifiant, donc rien qui se localise directement. Le service lit les index des classes et des spécialisations jouables en anglais et en français, les rapproche par identifiant, et indexe le résultat sur le nom anglais mis sous la forme exacte des slugs de Blizzard. Cela fait quatre appels, mis en cache trente jours par région sous `wow_playable_names:{region}`, et aucune table de correspondance à maintenir dans le dépôt.

Il rend `null` pour un nom qu'il ne sait pas résoudre. `PvpBracketClassifier` retombe alors sur le slug mis en forme. Un index injoignable donne une carte vide plutôt qu'une erreur : l'onglet JcJ et les classements restent affichables, en anglais.

`classNames()` et `raceNames()` rendent les noms des classes et des races par identifiant, dans la langue de la page, pour la liste de personnages enregistrée sur le joueur. Chacune coûte un appel, gardé trente jours par langue et par région ; un index injoignable donne une carte vide, qui n'est pas gardée.

---

## `PvpProfileService`

Le PvP d'un personnage, lu à la volée : aucune table, aucun import. Il est chargé paresseusement par l'onglet PvP, pour ne rien coûter aux personnages qui n'en font pas.

| Méthode | Retour | Description |
|---|---|---|
| `getForCharacter(string $realm, string $name)` | `PvpProfile\|null` | Résumé, brackets joués et paliers, normalisés par `PvpProgressAggregator`. |

Le résumé donne la liste des brackets joués, interrogés ensuite en parallèle. Les paliers rencontrés sont résolus par leur nom et leur media, puis mis en cache un par un sous `pvp_tier:{id}` (trente jours, forme `{name, icon_url}`) : deux personnages du même rang ne coûtent qu'un appel. Le résultat complet est mis en cache quinze minutes sous `pvp_profile:{realm}:{name}`, absence de PvP comprise.

---

## `PvpLeaderboardService`

Les classements PvP officiels de la saison, servis en direct par l'API.

| Méthode | Retour | Description |
|---|---|---|
| `availableBrackets()` | `list<{key, label, brackets}>` | Brackets classés de la saison, regroupés par mode, « Toutes spés » en tête. |
| `leaderboard(string $bracket, int $page = 1, ?string $search = null)` | `LeaderboardPage` | Une page de cinquante lignes, filtrée sur le nom ou le royaume. Un bracket inconnu retombe sur `3v3`. |

L'index des classements est mis en cache un jour sous `pvp_leaderboard_index:{saison}`. Un classement complet pèse plusieurs Mo : seules les colonnes affichées (`LeaderboardRow`) sont gardées, une heure, sous `pvp_leaderboard:{saison}:{bracket}`.

---

## `AccountTodoService`

La page « À faire » du compte : fait avancer les deux calculs dont elle dépend, puis confie la liste à `TodoListBuilder`.

| Méthode | Retour | Description |
|---|---|---|
| `getOrCompute(string $battleTag)` | `AccountTodoStatus` | `unauthenticated` ; `computing` à l'étape `account`, avec l'avancement du score du compte (un personnage de plus par appel) ; `computing` à l'étape `characters`, avec le `jobId` du calcul inter-personnages ; `failed` quand ce job a échoué ; `ready` avec `{categories, characters, updatedAt}`. |
| `refresh()` | `void` | Invalide le score du compte et le calcul inter-personnages, et oublie le job attendu : les deux repartent au prochain appel. |

Le calcul inter-personnages n'est lancé qu'une fois : son `jobId` est retenu une heure sous `account_todo:cross_character_job:{bnet_user_id}`, et les appels suivants suivent ce job au lieu d'en relancer un. Un job en échec est oublié, pour que le suivant en relance un. Les références que les deux calculs ne portent pas sont lues à chaque appel : la faction des quêtes dans `wow_quests`, les réputations suivies dans `FactionReference`. `updatedAt` est la plus ancienne des deux dates de calcul.

---

## `TaleboundAccountService`

La vue « Talebound » du compte : ce que le compte possède des récompenses du mode. Tout ce que le mode récompense est commun au compte. Montures, mascottes et jouets viennent donc des endpoints de compte `profile/user/wow/collections/{mounts,pets,toys}`, lus avec le jeton du joueur. Sans jeton valide, ces trois types sont indisponibles et la vue n'est pas gardée en cache. Les hauts faits, partagés par le compte, et les titres qu'ils donnent sont lus sur le personnage le plus haut niveau, listé sans avatars par `UserCharacterService::getUserCharactersWithoutAvatars()`. Cela fait cinq appels, sans job, gardés quinze minutes par compte et par langue, les noms suivant la page. Un appel qui échoue (`GuzzleException`, réponse hors contrat) rend son type ou les hauts faits indisponibles, jamais la vue entière. Un compte sans personnage n'a ni hauts faits ni titres.

| Méthode | Retour | Description |
|---|---|---|
| `get()` | `AccountTaleboundStatus` | `unauthenticated`, ou `ready` avec `{talebound, updatedAt}` : le bloc de `TaleboundProgressAggregator` et l'heure du calcul. |
| `refresh()` | `void` | Oublie la vue gardée dans les deux langues. |

Ce que le suivi ne couvre pas, et pourquoi. Le prix des récompenses en Argent entrelacé (Bound Silver, monnaie 3361) ne figure ni dans l'API ni dans les tables DB2 (`ItemExtendedCost`, `PerksVendorItem`, `CollectableSourceVendor`), et les guides tiers se contredisent : il n'est pas affiché. Le solde de la monnaie n'est pas exposé (`data/wow/currency/index` répond 404, et le profil n'a pas d'endpoint de monnaies). Les décorations et les apparences vendues dans le mode ne portent aucune marque qui les rattache à Talebound, ni texte de source, ni étiquette, ni ensemble : elles ne sont pas suivies, et le seront le jour où le client les marquera comme il marque déjà montures, mascottes et jouets.

---

## `WeeklyActivityService`

La page « Semaine » du compte : ce qu'il reste à chaque personnage avant la remise à zéro. Le calcul tourne dans `ComputeWeeklyActivityJob`, et sa mise en forme revient à `WeeklyActivityBuilder`. Le job reçoit la langue de la page qui l'a demandé et l'applique avant de lire Blizzard ; le résultat et le job en attente sont clés par langue, puisque raids et donjons y portent les noms de Blizzard.

| Méthode | Retour | Description |
|---|---|---|
| `getOrCompute(string $battleTag)` | `AccountWeekStatus` | `unauthenticated` ; `ready` avec `{characters, belowMaxLevel, maxLevel, updatedAt}` quand la semaine est en cache, ou vide pour un compte sans personnage ; `computing` avec le `jobId` du calcul ; `failed` quand ce job a échoué. Un compte sans BattleTag en session lève `MissingBattleTagException`. |
| `refresh()` | `void` | Oublie la semaine calculée et le job attendu : le prochain appel relance un calcul. |
| `computeAndStore(string $bnetUserId, array $characters, DateTimeImmutable $now)` | `void` | Le travail du job. La semaine n'est pas gardée si le joueur a supprimé ses données pendant le calcul. |
| `markJob(string $jobId, string $status)` | `void` | L'état du job, gardé une heure sous `weekly_activity_job:{jobId}`. |

- **Un seul job** : son `jobId` est retenu une heure sous `weekly_activity:pending:{bnet_user_id}`, et les appels suivants le suivent. Un job en échec est oublié, et l'appel suivant en relance un.
- **Appels Blizzard** : deux réponses de profil par personnage au niveau maximum (`encounters/raids`, `mythic-keystone-profile`), par `BlizzardApiClient`, donc sous `RateLimitingMiddleware` et `HourlyBudgetGuard`. Les personnages plus bas ne sont pas lus. Un personnage qui répond 404 reste à zéro ; toute autre erreur fait échouer le job plutôt que d'afficher une semaine fausse.
- **Raids et donjons de la saison** : le journal (`RaidJournal`) des raids où au moins un personnage du compte est entré, Blizzard ne listant les raids de la saison nulle part ailleurs ; les donjons de `BlizzardApiClient::getCurrentMythicDungeons()`.
- **Fraîcheur** : la semaine est gardée sous `weekly_activity:{bnet_user_id}` quinze minutes, jamais au-delà de la prochaine remise à zéro (`WeeklyReset::nextResetAt()`). `updatedAt` est l'heure du calcul.

---

## La page « À faire » (`app/Application/Services/Todo/`)

Ce qu'il reste à faire sur tout le compte, pour la page `/mon-compte/a-faire`.

### `TodoListBuilder`

Classe pure : elle reçoit le profil virtuel du compte (`AccountScoreResult`, celui que construit `AccountScoreService`) et le résultat du calcul inter-personnages (`CrossCharacterResult`), plus les références qu'ils ne portent pas, et rend une liste de catégories, sans lire de cache ni appeler l'API. Elle reçoit à la construction la langue de la page (`AppServiceProvider` la lie à `AppLocale::current()`), qui choisit le Wowhead des liens.

| Méthode | Retour | Description |
|---|---|---|
| `build(array $accountProfile, array $crossCharacter, array $characters, array $questFactions, array $trackedFactions)` | `list<TodoCategory>` | Les catégories entamées et incomplètes, toutes, sans plafond : le filtrage se fait dans le navigateur. `$characters` donne le nom et la faction de chaque personnage, `$questFactions` la faction des quêtes qui en ont une, `$trackedFactions` les réputations suivies avec leur extension. |

- **Catégories** : montures, mascottes et décorations par source (un élément sans source n'entre dans aucune) ; hauts-faits par catégorie, quêtes par zone, réputations et recettes par extension, chacune avec son `expansionId`. Une catégorie sans élément obtenu ou sans élément manquant est écartée.
- **Ordre** : le moins d'éléments manquants d'abord, puis le pourcentage d'avancement le plus haut.
- **Éléments** : au plus `MAX_ITEMS_SHOWN` (20) éléments manquants par catégorie, avec `missingMore` pour le reste. Chacun porte son lien Wowhead (`spell=`, `npc=`, `item=`, `achievement=`, `quest=`, `faction=`, une recherche sur le nom à défaut d'identifiant), un `detail` (statut d'une réputation, niveau du métier) et `doers`, qui dit qui peut le faire.
- **Qui peut le faire** : tout le compte pour une collection, un haut-fait ou une réputation jamais rencontrée ; les personnages de la faction pour une quête (une quête qu'aucun personnage ne peut faire sort de la liste) ; le personnage le plus avancé pour une réputation ; le personnage le plus avancé dans le métier pour l'extension d'une recette (sans lui, les recettes de cette extension ne sont pas proposées).

### `TodoDimension` et `TodoScope`

Énumérations du contrat avec le front : la dimension d'une catégorie (`mounts`, `pets`, `decor`, `achievements`, `quests`, `reputations`, `recipes`) et la portée de `doers` (`account` pour n'importe quel personnage du compte, `characters` pour les personnages nommés).


### `WeeklyActivityBuilder`

Ce qu'il reste à faire à chaque personnage avant la remise à zéro, pour la page `/mon-compte/semaine`. Classe pure : elle reçoit, par personnage, son nom, son royaume, son niveau, sa classe et ses deux réponses Blizzard (`CharacterRaidsResponse`, `MythicKeystoneProfileResponse`, nulles s'il n'a rien fait), le journal des raids de la saison (tous les boss de chaque raid, en français), les donjons de la saison et l'instant présent.

| Méthode | Retour | Description |
|---|---|---|
| `build(array $characters, array $raidJournal, array $seasonDungeons, DateTimeImmutable $now)` | `WeeklyActivity` | `characters`, les personnages au niveau maximum, triés ; `belowMaxLevel`, le nombre de personnages écartés ; `maxLevel`, le plus haut niveau du compte. |

- **Niveau maximum** : le plus haut niveau parmi les personnages reçus. En dessous, ni Grande Chambre forte ni contenu de la saison : le personnage est écarté et compté.
- **Raid** : les victoires de la pseudo-extension 505 postérieures à la dernière remise à zéro (`WeeklyReset`) donnent les paliers (`GreatVault::raid()`). `remaining` liste, raid par raid du journal et difficulté par difficulté, les boss encore à battre cette semaine ; une difficulté où tout est battu disparaît, et un raid battu dans toutes ses difficultés aussi. La réponse de Blizzard ne liste que les boss déjà battus : la liste complète vient du journal. Une difficulté inconnue du site est laissée de côté plutôt que de faire échouer la page.
- **Mythique+** : les clés de la semaine (`current_period`) donnent les paliers (`GreatVault::mythicPlus()`) ; `missingDungeons` nomme les donjons de la saison sans clé cette semaine. Une clé sans niveau ou sans donjon est ignorée.
- **Tri** : `nextSlotGap`, le plus petit nombre de boss ou de donjons manquant pour un prochain palier, raid et Mythique+ confondus, du plus petit au plus grand ; à égalité, le plus de paliers atteints d'abord, puis le nom. Un personnage à la chambre forte remplie (`nextSlotGap` nul) passe en dernier.

---

## Le rapport des extensions (`app/Application/Expansion/`)

Ce que `/admin/expansions` produit et affiche : l'écart entre l'extension actuelle de chaque élément actif et celle que les preuves versionnées proposent. Produire un rapport n'écrit rien dans les tables du catalogue, c'est le reclassement qui l'applique.

**`ElementClassifier`** est la seule porte d'entrée de la règle de classement : il reçoit un type, un identifiant et les preuves chargées, appelle la méthode d'`ExpansionClassifier` propre au type et rend une `Classification`, l'extension avec son `ElementOrigin`. Le rapport, le reclassement et les imports y passent tous. Aucun autre code n'appelle `ExpansionClassifier` ni ne construit une origine.

**`ImportExpansionPolicy`** décide si un import classe l'élément qu'il relit ou garde son extension, et rend un `ImportedExpansion`. La règle est décrite avec [l'import](11-import.md#lextension-pendant-un-import).

**`ExpansionReportProducer`** lit les preuves, classe les éléments d'`ActiveCatalogue` et enregistre le rapport. Un import en cours lève `ImportAlreadyRunningException`, un fichier de preuves absent ou mal formé lève `UnreadableEvidenceException`, et rien n'est écrit dans ces deux cas. La lecture du catalogue et l'écriture du rapport tiennent dans une seule transaction en `REPEATABLE READ` : le rapport décrit un seul état du catalogue, et il existe en entier ou pas du tout. La trace « qui a produit quoi » part dans `AdminAudit` après l'enregistrement. Seuls les éléments à lire un par un ont une ligne à eux ; les autres sont comptés. C'est `ClassifiedElement`, un élément avec ses preuves, son palier et l'extension proposée, qui le décide : déplacés, invalides, non classés, en désaccord, hauts faits que Blizzard laisse entre Draenor et Legion et que le site ne classe pas, recettes arrivées avec une autre extension que celle de leur palier.

**`ExpansionSampleDraw`** tire l'échantillon pendant la lecture du catalogue : dix éléments par type, parmi ceux que le rapport classe. Chaque élément a la même chance d'y rester, et seuls les éléments retenus sont en mémoire. Le tirage est enregistré avec le rapport, chaque lecture rend donc les mêmes.

**`ActiveCatalogue`** lit les éléments actifs des six types, un `CatalogueElement` à la fois : type, identifiant, nom, extension actuelle. Les montures et les mascottes n'ont pas de colonne d'extension, la leur est donc `null`.

**`ExpansionReportReader`** relit le dernier rapport pour la page : en-tête, tuiles, synthèse et liste des écarts. `ReportView` énumère les vues de la page, et les trois autres ont chacune leur lecteur :

- **`ExpansionDisagreements`** : les éléments que Blizzard et ATT datent différemment, avec leur nombre par type.
- **`DraenorLegionComparison`** : les hauts faits que Blizzard ne départage pas, avec la réponse d'ATT et celle de `DraenorLegionOrder`. `DraenorLegionAnswer` dit si ATT donne la même extension, l'autre, ou aucune des deux.
- **`ExpansionSample`** : les éléments tirés, sans leur extension actuelle, qui influencerait le contrôle.

**`ReportItems`** met les éléments en forme pour ces listes, par page de 50, triés par type, dans l'ordre de la synthèse, puis par identifiant. **`WowheadReferences`** donne à chaque élément listé l'identifiant de sa page Wowhead, lu dans le catalogue du jour : objet d'une apparence, sort d'une monture ou d'une recette, créature d'une mascotte.

**`ExpansionReportTotals`** additionne tous les totaux de la page à partir des `ReportCount`, les comptes par type, extension actuelle, extension proposée et source : par type et pour la base entière, par extension avant et après, et les six plus gros déplacements. `changed` compte les éléments dont l'extension serait différente : un élément déjà non classé qui le reste est de nature « non classé » sans changer pour autant. `missingTypes()` nomme les types qu'un rapport ne contient pas, parce qu'il est plus ancien qu'eux ou que le catalogue n'en avait alors aucun d'actif.

**`ChangesFilter`** retient les filtres de l'adresse que la page propose vraiment. Une valeur inconnue est ignorée, un ancien lien ouvre donc toujours la liste. `ListedNature` énumère ce que la liste montre ; `off_tier`, les recettes arrivées hors de leur palier, impose le type recette.

### Le reclassement

**`ExpansionReclassifier`** donne à chaque quête, haut fait et recette actif l'extension que le rapport propose, avec son origine. Les éléments inactifs et les trois autres types ne sont pas touchés. Les preuves sont lues une seule fois : l'empreinte contrôlée est celle des preuves appliquées. Tout le reste tient dans une transaction, qui verrouille les trois tables avant de lire quoi que ce soit : le site continue de les lire, un import qui démarre attend. Si le nombre d'éléments actifs d'un type diffère à la fin, `ActiveCatalogueChangedException` annule tout. Un reclassement qui ne changerait ni extension ni origine n'écrit rien et garde le précédent. La trace « qui a appliqué quoi » part dans `AdminAudit` après la validation, puis les compteurs de la barre latérale et le plan de site de la base sont vidés.

`undo()` rend à chaque élément du point de retour l'extension et l'origine qu'il avait, même si un import l'a daté, désactivé ou réactivé depuis. Un élément créé après le reclassement garde les siennes, y compris sous l'identifiant d'un élément supprimé : sa date de création le distingue. L'annulation suit le même chemin que le reclassement (transaction, verrou, décompte, trace, caches), mais ne demande ni rapport ni preuves. Elle pose `undone_at` et vide le point de retour : seul le dernier reclassement s'annule, une seule fois.

**`ReclassificationGate`** porte les conditions : aucun import en cours, des preuves lisibles, et un dernier rapport fait de ces mêmes preuves. Pour une annulation, `undoable()` exige le dernier reclassement, encore en vigueur. Un refus lève `ReclassificationRefusedException`, dont `ReclassificationRefusal` énumère les motifs. S'y ajoute `busy`, quand les tables restent occupées plus de 5 secondes. **`ReclassificationState`** passe les mêmes contrôles pour que la page annonce le refus avant le clic, et rend le dernier reclassement. Elle dit aussi si le dernier rapport décrit encore le catalogue : un reclassement appliqué depuis et toujours en vigueur le périme, comme l'annulation d'un reclassement qu'il avait déjà pris en compte.

**`ReclassificationAnnouncement`** dit ce que les joueurs en apprennent. `notice()` rend l'identifiant du dernier reclassement s'il n'est pas annulé, date de moins de 14 jours et n'est pas celui que le visiteur a déjà fermé. Cet identifiant est gardé en clair dans le cookie `wowplanet-expansion-notice`, écrit par le navigateur et exclu du chiffrement. `isInForce()` vaut pour tous les reclassements, sans limite de durée : il commande l'encadré de la FAQ (`hasReclassification`). Les deux lisent la base à chaque page, sans cache, pour qu'une annulation retire l'annonce aussitôt.

**`ReclassifiedCatalogue`** lit et écrit les trois tables. Il passe à côté d'Eloquent, qui daterait les lignes : `updated_at` ne date que les écritures d'import, sur lesquelles `RowTallyCounter` compte. Avant d'écrire, il copie l'extension et l'origine de chaque élément modifié dans `expansion_restore_points`, à la place du point de retour précédent.

### La recherche d'une origine

**`OriginSearch`** cherche les quêtes, hauts faits et recettes actifs dont le nom français ou anglais contient le texte, sans tenir compte de la casse, des accents, des ligatures ni de la forme des apostrophes : « l'oeil de yot » trouve « L’œil de Yotnar ». Il compare avec `ILIKE` les noms passés par `unaccent`, l'extension PostgreSQL qu'une migration installe. Les signes `%`, `_` et `\` sont cherchés tels quels. Un texte fait de chiffres trouve aussi l'élément de cet identifiant, placé en premier. Viennent ensuite les noms français dans l'ordre alphabétique, puis les types, puis les identifiants. La recherche des pages publiques reste sensible aux accents.

**`OriginQuery`** lit le texte, le type et la page de l'adresse, pour la page comme pour l'API.

## La santé vue du panneau (`app/Application/Health/`)

Ce que `/admin/health` affiche, section par section. C'est un outil de diagnostic, pas un tableau de bord de métriques : tout est lu à l'ouverture de la page, rien n'est historisé.

**Le serveur juge, la page affiche.** Chaque mesure porte un `HealthStatus` — `ok`, `warning`, `critical` ou `unavailable` — et, en cas d'anomalie, un libellé qui la nomme. Une anomalie n'est jamais laissée à l'interprétation d'un chiffre. `unavailable` n'est pas un degré de gravité : il signifie que la mesure elle-même n'a pas pu être faite.

**`HealthReport`** assemble les cinq sections — services, quota, queue, volumétries, erreurs récentes — et calcule chacune sous garde. Une base injoignable rend les volumétries `unavailable` sans faire tomber la page, et c'est ce qui permet au diagnostic de fonctionner justement quand quelque chose est en panne.

**`ServiceProbes`** vérifie PostgreSQL par un `select 1` et chaque connexion Redis nommée dans `database.redis` par un `ping`, chacune isolément. La limite est connue et assumée : la session et le limiteur de débit vivent sur Redis, donc un Redis entièrement arrêté empêche la page d'être servie. C'est alors `/up`, hors session, qui répond. Les sondes couvrent le reste : un index injoignable, ou une base qui ne répond plus sous une application encore debout.

**`BlizzardQuota`** situe le quota consommé sur l'heure glissante (`HourlyBudgetGuard::usedInWindow()`, sans second compteur) face aux trois plafonds : le quota publié par Blizzard, la limite que le client s'impose, et le plafond que les imports se réservent. Le statut est une fonction pure. Il passe à `warning` au-delà de `NEAR_CEILING_RATIO` (0,9) du plafond des imports, car un import lancé à ce moment-là passerait l'essentiel de son temps à attendre, et à `critical` à la limite appliquée.

**`QueueState`** compte les jobs de la queue `imports` en attente, différés et pris par le worker, et désigne l'import en cours par `CurrentImport`. Les différés sont comptés à part : un import qui attend la libération du quota se redispatche avec un délai, et le confondre avec un job en souffrance ferait croire à un worker arrêté. Une queue qui n'est pas sur Redis ne se mesure pas.

Elle liste aussi les jobs eux-mêmes : `running`, les jobs pris par le worker (sorted set `queues:imports:reserved`, dont le score est l'expiration de la réservation, d'où une prise à score − `retry_after`), et `waiting`, les jobs en attente dans l'ordre de la file (liste `queues:imports`, depuis leur `createdAt`). La source est la file Redis elle-même et non un registre tenu par les jobs : un job tué par une erreur fatale ou un redémarrage du worker disparaît avec la file, sans ligne fantôme. Chaque charge utile est lue par **`QueuedJob`**, qui ne prend que l'étiquette publique `described`, à défaut le nom court de la classe (`displayName`), et `createdAt` — jamais `data`, où un job peut porter le jeton Blizzard d'un joueur. Une charge utile illisible lève `UnreadableQueuedJobException`, que `QueueState` attrape : le job est écarté de la liste avec un avertissement, sans faire tomber la page qui sert justement à diagnostiquer la file.

**`FailedJobs`** liste les jobs abandonnés par le worker, du plus récent au plus ancien, avec la première ligne de leur exception. Un job qui se décrit (`DescribedJob`) y est nommé par son étiquette publique, les autres par leur classe. La trace complète reste en base. Deux actions sont possibles, journalisées avec leur auteur :

- **relancer** passe par `queue:retry`, qui remet le job dans sa queue. C'est le worker qui le rejoue, jamais la requête HTTP. La relance est **refusée tant qu'un import tourne**, car un `RunImportJob` relancé à ce moment-là violerait la règle d'un seul import à la fois, et le job relancé ne sait pas prendre le verrou ;
- **supprimer** retire le job sans le rejouer.

Un uuid inconnu lève `FailedJobNotFoundException`, typiquement parce qu'un autre onglet a déjà traité le job. Un job dont la charge utile ne se relit plus lève `FailedJobNotRetryableException` : `queue:retry` doit désérialiser le job pour recalculer son `retryUntil`, ce qui échoue quand sa classe a été renommée ou supprimée depuis l'échec. Le job reste alors dans la liste, où seule la suppression peut encore le traiter.

**`CatalogueVolumetry`** compte chaque table par un `COUNT` direct, sans cache : la plus grosse, la garde-robe, compte autour de 49 000 lignes, ce qu'un `COUNT` PostgreSQL lit sans peine. Les tables du catalogue suivent `ImportStage::catalogue()`, si bien qu'une entité ajoutée à la chaîne d'import apparaît ici d'elle-même. Elles portent en plus la part de lignes actives et, pour celles qui ont une colonne `icon_url`, la part de lignes sans icône. Chaque table donne un `TableVolume` : une table du catalogue vide y est `critical`, alors qu'une table applicative vide ne signale rien.

**`ApplicationErrorLog`** rend les dernières erreurs du journal que tient `DatabaseErrorHandler`. La source est fixée côté serveur : la page ne désigne ni fichier ni canal, et ne devient donc jamais un lecteur de journaux paramétrable.
