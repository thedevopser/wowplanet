# Joueur connu

Chaque compte Battle.net qui se connecte devient un joueur connu : une ligne `players`, clé primaire `bnet_user_id` (le `sub` Battle.net). La table `users` et le modèle `User` n'y participent pas. Le code vit sous `app/Application/Player/`.

---

## Identité de la session : `CurrentPlayer`

`CurrentPlayer` est le seul lecteur et le seul écrivain des clés d'authentification de la session. Il est lié en `scoped()` : une instance par requête, jamais partagée d'une requête à l'autre. Un test d'architecture (`tests/Unit/Architecture/PlayerIdentityTest.php`) échoue si un autre fichier de `app/` lit `bnet_user_id` en session ou nomme `is_admin`, `blizzard_user_token`, `bnet_battletag` ou `owned_characters`.

Une session est identifiée quand elle porte un `bnet_user_id` dont la ligne `players` existe. Une session dont la ligne a disparu est traitée en anonyme et vidée de son identité : c'est ce qui rend anonyme, à sa requête suivante, un appareil dont le joueur a été supprimé ailleurs.

| Méthode | Retour | Description |
|---|---|---|
| `open(string $bnetUserId, bool $isAdmin)` | `void` | Pose l'identité, appelée par le callback, et par `RestoreRememberedLogin` avec `isAdmin` toujours faux. Elle efface d'abord l'identité précédente et les clés écrites avant l'existence de `players`. |
| `forget()` | `void` | Retire l'identité, le drapeau d'administration et les anciennes clés. |
| `close()` | `void` | La déconnexion : retire l'identité et invalide la session entière, qui change d'identifiant. |
| `comeFrom(?RememberedCredential $rememberedCredential)` | `void` | Reçoit de `RestoreRememberedLogin` ce que porte le navigateur de la requête. |
| `hasRememberedDevice()` | `bool` | Vrai quand ce navigateur ramènerait ce même joueur sans Battle.net. |
| `id()`, `requireId()`, `isIdentified()` | | `requireId()` lève `PlayerNotIdentifiedException` pour un anonyme. |
| `player()` | `?Player` | Le modèle, chargé une fois pour la valeur de session en cours. |
| `battleTag()` | `?string` | Nul pour un joueur repris par la migration et pas encore revenu. |
| `isAdmin()` | `bool` | Le drapeau `is_admin` posé par le callback, et seulement pour une session identifiée. |
| `userToken()` | `?string` | Le jeton déchiffré tant que `blizzard_token_expires_at` est futur, nul sinon. |
| `blizzardAccess()` | `?BlizzardAccess` | `Valid` tant que le jeton est lisible par `userToken()`, `Expired` sinon, nul pour l'anonyme. |
| `accountDataSyncedAt()` | `?CarbonImmutable` | `characters_synced_at` : de quand datent les données du compte, nul si elles n'ont jamais été lues. |
| `lastVisitDay()`, `rememberVisitDay(string $day)` | `?string`, `void` | Le dernier jour de visite compté pour cette session, effacé par `open()` et `forget()`. |
| `roster()` | `AccountRoster` | La liste des personnages enregistrée au dernier passage par Battle.net, vide pour l'anonyme. |

`ResolvesBnetUser`, `UserCharacterService`, `CrossCharacterService`, `TaleboundAccountService`, `WeeklyActivityService`, `AccountTodoService`, `HandleInertiaRequests`, `EnsureIsAdmin` et les contrôleurs qui ont besoin du BattleTag passent par lui.

---

## Connexion

### `PendingLogin`, `LoginOrigin`, `LoginTrigger`

Le lien vers `GET /auth/blizzard/redirect` dit d'où part la connexion et où revenir. `redirect()` valide ces paramètres et range le résultat, un `PendingLogin` immuable, en session sous `auth.pending_login` ; le callback le consomme une seule fois.

| Paramètre | Valeurs | Valeur absente ou inconnue |
|---|---|---|
| `from` | `LoginOrigin` : `database`, `character`, `account`, `other` | `other` |
| `list` | une clé de `ListingCollection`, retenue seulement avec `from=database` | aucune liste |
| `trigger` | `LoginTrigger` : `login`, `refresh` | `login` |
| `remember` | `1` | la connexion n'est pas mémorisée |
| `return` | un chemin relatif du site (`PendingLogin::SITE_PATH_PATTERN`) | absent : la page retenue par le compte (`url.intended`), puis l'accueil du compte ; refusé : l'accueil du compte de la langue |

Les valeurs se comparent telles quelles : `DATABASE` ou `Mounts` sont inconnues. Un chemin absolu, protocol-relative (`//`) ou commençant par `/\` est refusé, pour ne pas servir de redirection ouverte.

### `BattleNetLogin` et `PlayerRegistry`

Après l'échange du code, le callback lit `oauth/userinfo`. Une réponse sans `sub` utilisable, ou un `userinfo` en échec, fait échouer la connexion avec le message `auth.login.failed` : aucune session sans identité n'est ouverte. `BattleNetLogin` porte le `sub`, le BattleTag (nul s'il manque), le jeton et son échéance, calculée sur `expires_in` ; une durée absente ou qui n'est pas un entier rend le jeton échu dès la connexion.

`PlayerRegistry::recordLogin()` est le seul endroit où un joueur est créé. Il relit la liste des personnages sur `profile/user/wow` par `AccountRosterReader`, qui passe par `BlizzardApiClient` et donc par le limiteur et le budget horaire, puis écrit dans une transaction :

- la ligne `players` : créée avec `first_seen_at` au premier passage, BattleTag, jeton chiffré, échéance et `last_seen_at` mis à jour à chaque passage ;
- la liste des personnages et `characters_synced_at`, remplacées en entier quand la relecture réussit, laissées telles quelles quand elle échoue, sans faire échouer la connexion ;
- une ligne `player_logins` avec l'origine, la liste et le déclencheur du `PendingLogin`.

Le callback régénère ensuite l'identifiant de session, ouvre l'identité par `CurrentPlayer::open()` et journalise `Bnet user logged in` avec le seul `sub`. Les paramètres qui portent le jeton sont marqués `#[\SensitiveParameter]` : une trace d'exception ne le recopie pas.

### Le jeton à un seul endroit

Le jeton utilisateur ne vit que dans `players.blizzard_token`, chiffré par le cast `encrypted` et caché à la sérialisation du modèle. Il n'est ni en session, ni dans une charge de job, ni dans les props Inertia, ni dans les réponses JSON, ni dans les logs. `ComputeCrossCharacterJob` ne transporte plus de jeton : il prend le jeton applicatif au démarrage.

---

## Connexion mémorisée

Un joueur qui part se connecter avec `remember=1` est mémorisé 30 jours sur cet appareil. Sa session dure toujours `SESSION_LIFETIME` : c'est le cookie qui le ramène à la suivante, sans repasser par Battle.net.

### Le cookie et sa ligne

Le cookie `wowplanet_remember` porte `sélecteur:vérificateur`, deux valeurs aléatoires (`RememberedCredential`). Il est chiffré comme les autres cookies du site, et toujours `HttpOnly`, `Secure` et `SameSite=Lax` (`RememberedLoginCookie`, `app/Http/Auth/`). La table `remembered_logins` (modèle `RememberedLogin`) ne garde que le SHA-256 du vérificateur : une lecture de la base ne permet pas de reconstruire un cookie. La comparaison se fait en temps constant, par `hash_equals`.

`RememberedLoginRegistry` tient les règles :

| Méthode | Retour | Description |
|---|---|---|
| `remember(string $bnetUserId, ?RememberedCredential $replaced)` | `RememberedCredential` | Écrit une ligne valable 30 jours, retire celle que l'appareil portait et les lignes échues du joueur. Aucune tâche planifiée ne tourne en production : c'est ici que la table se vide. |
| `restore(RememberedCredential $rememberedCredential)` | `?string` | Le joueur de l'appareil, avec `last_used_at` mis à jour. Un sélecteur connu avec un mauvais vérificateur trahit un cookie volé ou rejoué : la ligne est supprimée. |
| `ownerOf(RememberedCredential $rememberedCredential)` | `?string` | La même réponse sans rien écrire. |
| `forget(RememberedCredential $rememberedCredential)` | `void` | Retire la ligne de cet appareil, et elle seule. |

L'échéance est fixée au passage par Battle.net et ne glisse pas avec les visites. Une nouvelle connexion ou une actualisation avec `remember=1` repart pour 30 jours. Une connexion sans `remember=1` retire la mémorisation que portait l'appareil : le dernier choix du joueur l'emporte.

### Le retour du joueur

Le middleware `RestoreRememberedLogin` est dans les groupes `web` et `api`, après l'ouverture de la session, et n'agit que si elle n'a pas d'identité. Avec un cookie valide, il régénère la session et y pose le joueur, avant que la page ou l'appel ne soit traité. Rien ne le signale au joueur. Le drapeau d'administration n'est jamais posé : l'administrateur repasse par Battle.net pour ouvrir le panneau. Un cookie inconnu, échu, illisible ou au mauvais vérificateur est oublié, et le visiteur reste anonyme.

`HandleInertiaRequests` partage `auth.rememberedDevice`. La notice du compte s'en sert pour ajouter `remember=1` à « Actualiser », et l'appareil reste ainsi mémorisé.

### La déconnexion

`POST /api/auth/logout` supprime la ligne de l'appareil, oublie le cookie et invalide la session. Les autres appareils du joueur restent mémorisés.

---

## La suppression par le joueur

L'onglet « Données » du compte (`/mon-compte/donnees`) dit ce que le site conserve et permet de tout effacer. `POST /api/account/data/delete` attend une `confirmation` : le BattleTag du joueur, casse et espaces autour ignorés, ou le mot `SUPPRIMER` (`DELETE` en anglais) quand le site ne connaît pas son BattleTag. `ErasureConfirmation` porte cette règle.

`PlayerDataEraser::erase(string $bnetUserId)` efface, dans une transaction :

- les lignes de `failed_jobs` dont `described.owner` est le joueur ;
- la ligne `players`, et par cascade toutes les tables qui portent un `bnet_user_id`.

Une transaction en échec n'efface rien et rend une erreur 500. Les clés de cache partent ensuite : si le cache ne répond pas, la suppression reste acquise, l'erreur est journalisée (`Player cache not erased`) et les clés expirent d'elles-mêmes en 24 heures au plus.

`AccountDataController` invalide alors la session, oublie le cookie de connexion mémorisée et laisse le message flash `account.delete.done`, affiché par l'accueil. Les autres appareils du joueur deviennent anonymes à leur requête suivante, sans message.

Hors de la suppression : les journaux, le canal `audit`, `application_errors` et l'historique des imports, qui garde le `bnet_user_id` de l'administrateur qui les a lancés.

### Les clés de cache : `PlayerCacheKeys`

Toute clé de cache qui nomme un joueur est construite par `PlayerCacheKeys`, et `for(string $bnetUserId)` en rend la liste complète, dans les deux langues. Une clé écrite ailleurs survivrait à la suppression : `PlayerCacheKeysInventoryTest` fait écrire chaque service et échoue si une clé manque à la liste. Les clés `cross_character:{jobId}` et `weekly_activity_job:{jobId}` n'y sont pas : elles ne portent qu'un état, sans rien du joueur, pendant une heure.

---

## Jour de visite

Chaque joueur identifié laisse une ligne par jour calendaire de Paris dans `player_visit_days` (`bnet_user_id`, `visited_on`, clé primaire sur les deux colonnes, index sur `visited_on`, cascade depuis `players`). Les comptes actifs et ceux qui reviennent se comptent sur cette seule table.

Le middleware `RecordVisitDay`, dans le groupe `web` avant `HandleInertiaRequests`, appelle `VisitDayRecorder::record()` sur les requêtes `GET`. Un appel à `api/`, une autre méthode ou un visiteur anonyme ne comptent pas. `VisitDayRecorder` calcule le jour par `ParisCalendar::dayOf()` : une page ouverte à 23 h 30 UTC un 31 décembre compte pour le 1er janvier. Si la session n'a pas encore compté ce jour, il écrit dans une transaction :

- la ligne, par `insertOrIgnore` : un second appareil, ou deux requêtes simultanées, n'en ajoutent pas d'autre ;
- `players.last_seen_at`, à l'heure de la requête ;
- l'événement `PlayerVisitDayRecorded` (`bnetUserId`, `visitedOn` au format `Y-m-d`), seulement quand la ligne vient d'être créée. Il est `ShouldDispatchAfterCommit` : une transaction annulée n'annonce rien. Un écouteur non mis en file ralentirait la page.

Le jour est ensuite retenu en session par `CurrentPlayer`, et les autres pages du jour n'écrivent rien. Il est effacé avec l'identité : un second joueur connecté dans le même navigateur a son propre jour de visite.

---

## Retours des joueurs : `app/Application/Returns/`

`/admin/returns` dit, mois par mois, si les joueurs reviennent. `ReturnsReport::measure()` lit `player_visit_days` et `player_logins` à chaque affichage, sans appel à Blizzard et sans cache : un chiffre en cache survivrait à la suppression d'un joueur qu'il compte.

| Objectif | `ReturnsObjective` | Ce qui compte | Passable | Bon |
|---|---|---|---|---|
| Comptes qui reviennent | `ReturningAccounts` (`okr1`) | au moins deux jours de visite distincts dans le mois | 5 | 12 |
| Comptes actifs | `ActiveAccounts` (`okr2`) | une visite dans les 90 jours qui finissent le dernier jour du mois, ou aujourd'hui pour le mois en cours ; référence de 42 comptes au 26/12/2026 | 50 | 65 |
| Connexions depuis la base | `DatabaseLogins` (`okr3`) | une connexion d'origine `database` et de déclencheur `login`, au mois de Paris | 5 | 15 |

- `ReturnsPeriod` porte les douze mois, du onzième mois précédent au mois en cours, et la fenêtre de 90 jours de chacun.
- `ReturnsQueries` est la seule classe qui touche la base. Elle écarte le compte `ADMIN_BNET_ID` des trois comptages. Rien n'écarte un joueur supprimé : ses lignes sont parties en cascade.
- `ReturnsReportBuilder` transforme les comptes bruts en rapport, sans accès à la base : statut de chaque mois (`MonthStatus`), seuil atteint (`ReachedThreshold`), dernier mois complet et son écart, fenêtre incomplète. Le front n'en recalcule rien.
- `ReturnsMilestone::declared()` liste les mois de mise en ligne à repérer. La pull request qui livre la fonctionnalité y ajoute le sien.

La mesure commence au mois de la première visite enregistrée, administrateur compris. Avant lui, un mois est « sans mesure » et sa valeur est nulle ; à partir de lui, un mois sans ligne vaut 0. Une fenêtre de 90 jours ouverte avant ce mois sous-estime les comptes actifs : `partialWindow` le signale.

---

## Jeton expiré et actualisation

Un jeton échu ou absent ne déconnecte pas le joueur et ne le renvoie jamais de lui-même vers Battle.net. Le compte reste servi :

- la liste des personnages est celle de `players.characters`, nommée dans la langue de la page par `PlayableNameService` et sans avatars, qui ne sont pas stockés ; le score, « À faire » et « Semaine » se calculent à partir d'elle, avec le jeton applicatif ;
- la vue Talebound garde ses hauts faits et ses titres, et rend indisponibles les montures, mascottes et jouets, que seul le jeton du joueur ouvre. Elle invite alors à actualiser le compte plutôt qu'à réessayer. Cette vue partielle n'est pas mise en cache, pour ne pas survivre à une actualisation.

`HandleInertiaRequests` partage `auth.blizzardAccess` (l'énumération `BlizzardAccess`, `valid` ou `expired`, et `null` pour l'anonyme) et `auth.accountDataAt` (date ISO 8601 de `characters_synced_at`, ou `null`). Quand l'accès est `expired`, la page du compte et la fiche d'un de ses personnages affichent `AccountDataNotice`, avec la date quand elle est connue. « Actualiser » part vers `/auth/blizzard/redirect` avec `trigger=refresh` et la page en `return`. Au retour, `player_logins.trigger` vaut `refresh`, ce qui tient ces passages hors du compte des connexions, et le message flash `auth.notice.refreshed` s'affiche en toast.

---

## Liste des personnages : `AccountRoster` et `RosterCharacter`

`players.characters` est une colonne `jsonb` lue et écrite par le cast `AccountRosterCast`, qui rend un `AccountRoster` immuable. Une entrée porte `id`, `name`, `realm`, `realmSlug`, `level`, `classId`, `raceId` et `faction` (`ALLIANCE` ou `HORDE`) ; les libellés de classe, de race et de faction dépendent de la langue et ne sont pas stockés. Une entrée de forme inattendue lève `UnexpectedValueException` plutôt que de rendre un personnage aux champs vides.

`AccountRoster::owns(realmSlug, name)` décide la propriété d'un personnage, sans tenir compte de la casse et sans appel à Blizzard : c'est ce que lit `CharacterSheetGate`. `highestLevels(limit)` rend les personnages de plus haut niveau, à niveau égal par nom.

### Accès à une fiche : `CharacterSheetGate`

`CharacterSheetGate::accessTo(realmSlug, name)` est la seule règle d'accès à une fiche personnage, pour sa page comme pour ses endpoints JSON. Elle rend un `SheetAccess` :

| Valeur | Quand | Page | JSON |
|---|---|---|---|
| `Granted` | le personnage est dans la liste du joueur | la fiche | les données |
| `Anonymous` | la session n'est pas identifiée | invitation à se connecter, 200 | 401 |
| `Refused` | le personnage n'est pas dans la liste | refus, 403 | 403 |

Aucune des trois décisions n'appelle Blizzard. Un personnage créé ou transféré depuis le dernier passage par Battle.net est donc refusé jusqu'à l'actualisation que propose le refus. Une nouvelle route qui nomme un personnage par `realm` et `name` porte le middleware `character.owner` : `CharacterSheetAccessTest` échoue sinon.

---

## Reprise et cascade

La migration `backfill_players_and_add_foreign_keys` reprend les comptes déjà présents, en une seule transaction et sous `LOCK TABLE … IN SHARE ROW EXCLUSIVE MODE`, pour qu'aucune écriture de l'ancien code ne s'intercale :

1. les lignes de `cross_character_data`, `character_tasks` et `character_favorites` dont le `bnet_user_id` est vide sont supprimées : elles n'appartiennent à personne ;
2. chaque autre `bnet_user_id` de ces trois tables reçoit sa ligne `players`, BattleTag nul, `first_seen_at` et `last_seen_at` à la plus ancienne et à la plus récente des dates qu'il a laissées, à défaut l'heure de la migration ;
3. les trois tables reçoivent leur clé étrangère vers `players` en `ON DELETE CASCADE`.

Un échec à n'importe quelle étape laisse les quatre tables dans leur état d'avant. Le SQL est écrit en dur : les modèles évolueront, la migration non.

Toute colonne `bnet_user_id` hors de `players` porte cette clé étrangère en cascade. `tests/Feature/Database/PlayerForeignKeysTest.php` lit `information_schema` et échoue si une table l'oublie : supprimer la ligne `players` suffit à effacer les données du joueur en base.

Au déploiement, une session ouverte avant la reprise, dont le compte n'avait ni tâche, ni favori, ni calcul, n'a pas de ligne `players` : elle est traitée en anonyme et le joueur repasse une fois par Battle.net. Une session dont le compte a été repris est identifiée, mais sans jeton en base tant qu'il n'est pas repassé par Battle.net.
