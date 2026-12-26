# Joueur connu

Chaque compte Battle.net qui se connecte devient un joueur connu : une ligne `players`, clé primaire `bnet_user_id` (le `sub` Battle.net). La table `users` et le modèle `User` n'y participent pas. Le code vit sous `app/Application/Player/`.

---

## Identité de la session : `CurrentPlayer`

`CurrentPlayer` est le seul lecteur et le seul écrivain des clés d'authentification de la session. Il est lié en `scoped()` : une instance par requête, jamais partagée d'une requête à l'autre. Un test d'architecture (`tests/Unit/Architecture/PlayerIdentityTest.php`) échoue si un autre fichier de `app/` lit `bnet_user_id` en session ou nomme `is_admin`, `blizzard_user_token`, `bnet_battletag` ou `owned_characters`.

Une session est identifiée quand elle porte un `bnet_user_id` dont la ligne `players` existe. Une session dont la ligne a disparu est traitée en anonyme et vidée de son identité : c'est ce qui rend anonyme, à sa requête suivante, un appareil dont le joueur a été supprimé ailleurs.

| Méthode | Retour | Description |
|---|---|---|
| `open(string $bnetUserId, bool $isAdmin)` | `void` | Pose l'identité, appelée par le callback seul. Elle efface d'abord l'identité précédente et les clés écrites avant l'existence de `players`. |
| `forget()` | `void` | Retire l'identité, le drapeau d'administration et les anciennes clés. |
| `id()`, `requireId()`, `isIdentified()` | | `requireId()` lève `PlayerNotIdentifiedException` pour un anonyme. |
| `player()` | `?Player` | Le modèle, chargé une fois pour la valeur de session en cours. |
| `battleTag()` | `?string` | Nul pour un joueur repris par la migration et pas encore revenu. |
| `isAdmin()` | `bool` | Le drapeau `is_admin` posé par le callback, et seulement pour une session identifiée. |
| `userToken()` | `?string` | Le jeton déchiffré tant que `blizzard_token_expires_at` est futur, nul sinon. |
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

## Liste des personnages : `AccountRoster` et `RosterCharacter`

`players.characters` est une colonne `jsonb` lue et écrite par le cast `AccountRosterCast`, qui rend un `AccountRoster` immuable. Une entrée porte `id`, `name`, `realm`, `realmSlug`, `level`, `classId`, `raceId` et `faction` (`ALLIANCE` ou `HORDE`) ; les libellés de classe, de race et de faction dépendent de la langue et ne sont pas stockés. Une entrée de forme inattendue lève `UnexpectedValueException` plutôt que de rendre un personnage aux champs vides.

`AccountRoster::owns(realmSlug, name)` décide la propriété d'un personnage, sans tenir compte de la casse et sans appel à Blizzard : c'est ce que lit `UserCharacterService::ownsCharacter()`.

---

## Reprise et cascade

La migration `backfill_players_and_add_foreign_keys` reprend les comptes déjà présents, en une seule transaction et sous `LOCK TABLE … IN SHARE ROW EXCLUSIVE MODE`, pour qu'aucune écriture de l'ancien code ne s'intercale :

1. les lignes de `cross_character_data`, `character_tasks` et `character_favorites` dont le `bnet_user_id` est vide sont supprimées : elles n'appartiennent à personne ;
2. chaque autre `bnet_user_id` de ces trois tables reçoit sa ligne `players`, BattleTag nul, `first_seen_at` et `last_seen_at` à la plus ancienne et à la plus récente des dates qu'il a laissées, à défaut l'heure de la migration ;
3. les trois tables reçoivent leur clé étrangère vers `players` en `ON DELETE CASCADE`.

Un échec à n'importe quelle étape laisse les quatre tables dans leur état d'avant. Le SQL est écrit en dur : les modèles évolueront, la migration non.

Toute colonne `bnet_user_id` hors de `players` porte cette clé étrangère en cascade. `tests/Feature/Database/PlayerForeignKeysTest.php` lit `information_schema` et échoue si une table l'oublie : supprimer la ligne `players` suffit à effacer les données du joueur en base.

Au déploiement, une session ouverte avant la reprise, dont le compte n'avait ni tâche, ni favori, ni calcul, n'a pas de ligne `players` : elle est traitée en anonyme et le joueur repasse une fois par Battle.net. Une session dont le compte a été repris est identifiée, mais sans jeton en base tant qu'il n'est pas repassé par Battle.net.
