# Couche Domain

Contient la logique métier pure, sans dépendance vers Laravel ou la base de données.

---

## Value Objects (`app/Domain/ValueObjects/`)

### `ExpansionId`

Value Object immuable représentant une extension WoW. Lance `InvalidArgumentException` si la valeur est hors plage.

**Constantes**

| Constante | Valeur | Extension |
|---|---|---|
| `CLASSIC` | `0` | World of Warcraft Classic |
| `BURNING_CRUSADE` | `1` | The Burning Crusade |
| `WRATH_OF_THE_LICH_KING` | `2` | Wrath of the Lich King |
| `CATACLYSM` | `3` | Cataclysm |
| `MISTS_OF_PANDARIA` | `4` | Mists of Pandaria |
| `WARLORDS_OF_DRAENOR` | `5` | Warlords of Draenor |
| `LEGION` | `6` | Legion |
| `BATTLE_FOR_AZEROTH` | `7` | Battle for Azeroth |
| `SHADOWLANDS` | `8` | Shadowlands |
| `DRAGONFLIGHT` | `9` | Dragonflight |
| `THE_WAR_WITHIN` | `10` | The War Within |
| `MIDNIGHT` | `11` | Midnight |
| `UNCLASSIFIED` | `99` | Non classé — ce que rien ne date |

`UNCLASSIFIED` est hors de la suite des extensions à dessein. Une entrée que sa source ne rattache à aucune extension — un haut fait de la Voile d'hiver, de la Pêche, d'un champ de bataille — n'est pas du contenu d'origine, et la verser dans `CLASSIC` la déguiserait en contenu du jeu de base. La valeur est prise loin devant pour que la prochaine extension reste `12`.

Tout ce qui parcourt les extensions passe par `allSlugs()` et non par une borne `0..11` en dur, sans quoi ce seau disparaîtrait des agrégats.

**Méthodes**

| Méthode | Retour | Description |
|---|---|---|
| `toString()` | `string` | Nom complet de l'extension (ex. : `"The Burning Crusade"`) |
| `toOrdinal()` | `string` | Rang en français (ex. : `"la 1re extension"`) |
| `toSlug()` | `string` | Slug URL (ex. : `"burning-crusade"`) |
| `fromSlug(string $slug)` | `?self` | Construit depuis un slug, `null` si inconnu (statique) |
| `allSlugs()` | `array<int, string>` | Tableau complet `id → slug` (statique) |

---

### `EmptyAchievementsReason`

Pourquoi une extension ne liste aucun haut-fait. `for(ExpansionId, int)` rend `PredatesAchievements` pour Classic et The Burning Crusade, antérieures aux hauts-faits apparus avec Wrath of the Lich King, `AllDated` pour le groupe « Non classé » quand tout est daté, et `null` dès qu'il y a un haut-fait ou pour une autre extension. Un nombre négatif lève une `InvalidArgumentException`.

---

### `ScoreInput`

Entrée du calcul de score, commune au profil d'un personnage et au profil virtuel d'un compte. `CharacterProfileService` la remplit avec ce que les agrégateurs ont produit pour un personnage, `AccountScoreService` avec le cumul de tous les personnages du compte. La formule ne sait pas lequel des deux elle note, et c'est voulu : un seul barème, deux usages.

Le domaine ne décrit que ce que la formule lit. Chaque forme, déclarée en alias PHPStan sur la classe (`ScoreCollection`, `ScoreItem`, `ScoreProfession`, `ScoreRaid`…), est un sous-ensemble de ce que rendent les agrégateurs, et une clé absente vaut zéro. Un agrégateur peut donc enrichir sa sortie sans toucher au domaine.

| Entrée | Contenu |
|---|---|
| `collections` | Par extension, les compteurs `completed` / `total` des quêtes, hauts-faits et réputations. |
| `mounts`, `pets`, `decor` | Le catalogue complet, chaque entrée portant `is_completed`. |
| `appearances` | Par emplacement, les apparences collectées sur le total. |
| `professions` | Par métier et par extension, les recettes connues et les points de compétence. |
| `raids` | Le tier de raid courant, tel que le rend `RaidProgressAggregator`. `null` quand il n'a pas pu être lu. |
| `bestProfessionStats` | Le meilleur ratio de métier du compte, quand il est connu. |

---

### `ScoreDimension`

Une ligne du score : sa clé, son libellé, son poids, ses compteurs et sa note sur 100. Le drapeau `applicable` distingue deux situations que la note seule confond : « aucune donnée », qui sort la dimension du calcul, et « progression nulle », qui compte pour zéro. Le front s'en sert pour afficher la dimension grisée plutôt qu'à 0 %.

---

### `CompletionScore`

Le résultat du calcul : la note globale sur 100 arrondie au dixième, le rang qui en découle, la version de la formule qui l'a produite, et la liste complète des dimensions, applicables ou non, dans l'ordre d'affichage. C'est lui qui voyage jusqu'au front, dans `CharacterProfileDTO` comme dans le résultat du score de compte.

---

### `ScoreWeights`

Source unique de la pondération. Elle porte les neuf poids, dont la somme vaut 1, leurs libellés, et l'ordre des clés, qui est l'ordre d'affichage.

| Dimension | Poids |
|---|---|
| Quêtes | 0,13 |
| Hauts-faits | 0,20 |
| Réputations | 0,12 |
| Raids | 0,07 |
| Montures | 0,13 |
| Garde-robe | 0,12 |
| Mascottes | 0,08 |
| Décorations | 0,07 |
| Métiers | 0,08 |

Le JcJ n'y figure pas. Son onglet est chargé à la demande, après la fiche : au moment où le score est calculé, ses données n'existent pas encore, et il noterait à zéro tout profil qui ne joue qu'en JcE.

`VERSION` s'incrémente à tout changement de pondération. Elle entre dans la clé de cache du score de compte (`account_score:v{VERSION}:{forme}:{bnet_user_id}`) : changer le barème purge d'office les scores calculés avec l'ancien, sans commande à lancer.

---

### `TaleboundRewardKind`

Ce que le mode Talebound récompense, parmi ce que le site sait suivre : `mount`, `pet`, `toy`, `title`. Les décorations et les apparences n'y sont pas, rien de fiable ne les désignant comme venues du mode.

### `CatalogCollection`

Les sections du catalogue dont les sous-pages se découpent par une catégorie ou un emplacement importés : `mounts`, `pets`, `decors`, `appearances`. Elle dit à `CatalogCategoryLabels` dans quelle table chercher le libellé.

### `ObtainingSource`

Les façons d'obtenir un objet de collection qu'une introduction de liste sait nommer : vendeurs, hauts-faits, quêtes, réputation, butin de raid ou de donjon, monstres rares, trésors, butin du monde, métiers, JcJ, boutique, comptoir commercial, événements mondiaux, combats de mascottes, Marcheurs du temps, gouffres, promotions. La valeur de chaque cas termine la clé de sa tournure (`database.intro.source.*`), et l'ordre des cas départage deux façons qui apportent autant d'objets.

### `RaidDifficulty`

Énumération des difficultés de raid, dans les termes que Blizzard envoie (`LFR`, `NORMAL`, `HEROIC`, `MYTHIC`). `fromBlizzard()` refuse une difficulté inconnue par `InvalidWeeklyActivityException` ; `rank()` les ordonne de la plus facile (0) à la plus dure (3).

### Preuves d'extension

Une preuve date un élément du catalogue par les données de Blizzard, indépendamment du catalogue lui-même.

- `ClassifiedType` : les types d'éléments que les preuves datent. Quêtes, hauts faits, garde-robe, montures, mascottes et recettes, dans l'ordre où le rapport les montre.
- `ClientVersion` : la version complète d'un client, comme `4.4.2.60895`. Sa version majeure donne l'extension (`expansion()`), à un près, pour les clients Retail comme pour les clients Classic. Une version mal formée ou d'une extension inconnue lève `InvalidArgumentException`.
- `ClientContents` : les identifiants que porte un client.
- `ClientHistory` : les clients d'une famille, `retail()` ou `classic()`, du plus ancien au plus récent. `firstHolding()` rend la version du premier qui porte l'un des identifiants demandés. Une extension absente lève `IncompleteClientHistoryException` : les identifiants qu'elle a ajoutés seraient sinon datés de l'extension suivante.
- `BlizzardEvidence` : ce que les clients disent d'un élément, soit le premier client qui le porte (`firstClient()`, méthodes `client`, `spell` ou `item` selon ce qui a été cherché), soit l'extension qu'un client écrit à côté de son objet ou de sa catégorie (`declared()`, méthodes `item_expansion` et `category`), soit rien de décisif (`undecided()`, ou `silentCategory()` pour un haut fait dont la catégorie ne nomme aucune extension). `declared()` refuse toute extension autre que Draenor et Legion : ailleurs, la présence dans un client tranche mieux. `EvidenceMethod` énumère ces méthodes.
- `AttEvidence` : ce qu'AllTheThings (ATT) sait d'un élément, son plus ancien patch et les fichiers où il est rangé. `expansionOf()` tire l'extension du patch : `40003`, le patch 4.0.3, donne Cataclysm. Un élément connu sans patch n'a pas d'extension. `mergedWith()` réunit deux mentions du même élément et garde le patch le plus ancien.
- `RecipeTier` : le palier de métier d'une recette et l'extension que Blizzard lui donne, gardée telle qu'elle est lue. `expansion()` rend `null` pour un palier absent ou d'extension inconnue.
- `ExpansionVerdict` : l'extension proposée pour un élément, la source qui la prouve, une `EvidenceSource` (`blizzard`, `att`, `tier` pour le palier d'une recette, `identifier_order` pour un haut fait départagé par son identifiant, ou `none` quand rien ne le date), et le désaccord éventuel entre les deux premières.
- `ExpansionChange` : ce qu'un reclassement ferait à un élément. `between()` tranche dans cet ordre : `invalid` quand l'extension actuelle n'existe pas, `unclassified` quand rien ne le date, `first_dated` quand il n'avait pas d'extension, `moved`, puis `unchanged`. L'ordre garde visible une extension invalide même si l'élément n'est pas daté.

## Services (`app/Domain/Services/`)

### `ScoreCalculator`

Service pur, et seule implémentation de la formule de score. Il reçoit un `ScoreInput` et rend un `CompletionScore`, sans rien lire d'autre.

**La formule.** Chaque dimension est notée de 0 à 100, `completed / total`. La note globale est la moyenne de ces notes pondérée par `ScoreWeights`, puis divisée par la somme des poids *des seules dimensions applicables* — c'est la renormalisation.

**Pourquoi renormaliser.** Une dimension dont le total est nul n'a pas de données : le catalogue de la dimension est vide, l'API n'a rien rendu, ou le personnage n'a accès à aucun contenu mesurable. La noter zéro sanctionnerait le joueur pour une absence qui ne dépend pas de lui, et plafonnerait son score sous 100 quoi qu'il fasse. Elle sort donc du calcul, et son poids se répartit sur les autres à proportion des leurs. Un personnage dont le tier de raid n'a pas pu être lu est noté sur les 93 % de poids restants, ramenés à 100 : son score reste comparable à celui d'un personnage complet. À l'inverse, une dimension applicable où le joueur n'a rien fait compte bien pour zéro. Si aucune dimension n'est applicable, la note vaut 0.

**Les mesures qui ne sont pas un simple compte.**

- **Raids** : chaque boss du tier courant compte une fois, à la valeur de sa meilleure difficulté — 0,25 en outil de raid, 0,5 en normal, 0,75 en héroïque, 1 en mythique. `completed` est donc un équivalent-mythique : huit boss tués en normal valent quatre. Tuer un boss dans plusieurs modes ne le compte pas plusieurs fois.
- **Métiers** : le meilleur ratio de métier du compte, quand il est connu, prime sur le cumul du personnage courant. À défaut, les recettes connues sur le total du référentiel ; sans référentiel de recettes, les points de compétence sont la seule mesure disponible.
- **Garde-robe** : la somme des apparences collectées, emplacement par emplacement.

**Le rang** se lit sur la note globale : Légendaire à partir de 90, Épique à 75, Rare à 50, Commun à 25, Débutant en dessous.

Le score est calculé côté serveur et arrive au front déjà fait. Aucun composant ne refait le calcul.

---

### `PvpBracketClassifier`

Traduit le slug d'un bracket JcJ renvoyé par l'API en mode de jeu (arène, champs de bataille cotés, mêlée solo, blitz, autres) et en libellé français. Aucune liste de brackets n'est figée : le mode se déduit de la forme du slug, de sorte qu'un bracket ajouté par Blizzard reste affichable sans livraison, rangé au pire dans « Autres modes ».

Pour les brackets par spécialisation (`shuffle-priest-shadow`, `blitz-…`), il extrait la classe et la spécialisation, et compose un libellé court (« Ombre ») et un libellé complet (« Mêlée solo — Ombre »). `GROUPS` fixe l'ordre d'affichage des modes.

Il est partagé par l'onglet JcJ du profil (`PvpProgressAggregator`, `PvpProfileService`) et par la page des classements (`PvpLeaderboardService`), qui doivent nommer les mêmes modes de la même façon.

### `CharacterNamingRules`

Dit si un royaume et un nom de personnage peuvent exister avant qu'on interroge Blizzard. Un nom compte 2 à 12 lettres, de n'importe quel alphabet (`varimâ`, `гордунни`), sans chiffre, espace ni ponctuation ; un slug de royaume ne porte que des lettres ASCII, des chiffres et des tirets, sans égard à la casse. `assertPlausible()` lève `ImplausibleCharacterException` sinon. `CharacterController` l'appelle en tête de la page et de l'endpoint JSON : une URL comme `/character/stormscale/d` ne coûte plus aucun appel, puisque Blizzard ne pourrait y répondre que 404.

### `ResilientKeystone`

Porte la règle des clés résilientes du Mythique+ : un personnage est en « rési N » quand tous les donjons de la saison ont été terminés dans les temps au niveau N ou au-dessus, à partir de +12 (`MIN_LEVEL`). Le niveau rendu est plafonné à +25 (`MAX_LEVEL`).

`assess()` reçoit les donjons de la saison (nom par identifiant) et les clés du personnage (donjon, niveau, dans les temps ou non). Elle rend le niveau atteint, ou `null`, la meilleure clé dans les temps de chaque donjon de la saison, et pour chaque niveau cible de 12 à 25 les donjons qu'il reste à timer, dans l'ordre de la saison.

Une clé dans les temps vaut pour tous les niveaux inférieurs ou égaux au sien. Une clé hors temps ne compte jamais, quel que soit son niveau, et une clé d'un donjon hors saison est ignorée. Le niveau atteint est donc la plus basse des meilleures clés dans les temps, dès lors qu'aucun donjon n'est sous +12.

Une saison sans donjon ou une clé de niveau négatif lèvent `InvalidKeystoneDataException`.

### `WeeklyReset`

La remise à zéro hebdomadaire des serveurs européens : chaque mercredi à 4 h UTC toute l'année, comme les bornes des périodes Mythique+ que rend Blizzard, soit 5 h à Paris en hiver et 6 h en été. `lastResetAt()` et `nextResetAt()` la calculent à partir de l'instant donné, quel que soit son fuseau. `isThisWeek()` dit si une victoire, datée en millisecondes comme Blizzard la rend, est postérieure à la dernière remise à zéro ; zéro, une victoire jamais enregistrée, ne compte pas.

### `ParisCalendar`

Le jour calendaire des joueurs, celui de Paris quel que soit le fuseau du serveur. `dayOf()` rend le jour `Y-m-d` d'un instant, heure d'été comprise. `VisitDayRecorder` date les jours de visite avec elle.

### `GreatVault`

Les paliers de la Grande Chambre forte, calculés comme le jeu. `raid()` reçoit les boss battus dans la semaine avec leur difficulté : un boss battu dans plusieurs difficultés compte une fois, à la plus haute ; les paliers tombent à 2, 4 et 6 boss distincts (`RAID_THRESHOLDS`), et chacun vaut la difficulté de son n-ième boss, les boss rangés de la plus dure à la plus facile. `mythicPlus()` reçoit le niveau de chaque clé de la semaine : paliers à 1, 4 et 8 clés (`MYTHIC_PLUS_THRESHOLDS`), chacun valant le niveau de sa n-ième meilleure clé. Les deux rendent le nombre compté et, par palier, `threshold`, `reached` et `reward` (`null` tant qu'il n'est pas atteint). Une clé sous +2 lève `InvalidWeeklyActivityException`.

### `TaleboundSource`

Dit si un objet de collection vient du mode Talebound (« Les entrelacs de l'histoire », patch 12.1.7). Ni l'API ni aucune autre colonne DB2 ne le signale : seul le texte de source affiché en jeu, lu en anglais dans le socle, nomme le mode — `|cFFFFD200Talebound|r` pour une monture, `Vendor: Talebound` pour une mascotte, `Game Mode: |rTalebound` pour un jouet. `matches()` y cherche « Talebound » comme mot entier, sensible à la casse, qu'il soit précédé d'un code d'échappement de l'interface (`|r`, `|cAARRGGBB`) ou d'un caractère qui n'est pas une lettre. Vérifié sur la build 12.1.7.71319 : 10 montures, 5 mascottes et 2 jouets.


### `TaleboundProgress`

Où en est le compte dans le mode Talebound, type par type. `assess()` reçoit le catalogue (type et identifiant de chaque récompense) et, par valeur de type, les identifiants possédés. Elle rend une entrée par type, dans l'ordre de `TaleboundRewardKind` et même pour un type absent du catalogue : `available`, `owned`, `total`, `owned_ids` et `missing_ids`, ces deux listes dans l'ordre du catalogue. Un type dont la possession n'a pas pu être lue (`null` ou absent) est indisponible : son total reste connu, mais rien n'est déclaré possédé ni manquant. Un identifiant possédé deux fois compte une fois ; un même identifiant sous deux types fait deux récompenses. Un doublon dans le catalogue lève `InvalidTaleboundCatalogueException`.

### `CatalogCategoryLabels`

La clé de traduction du libellé de chaque catégorie importée, collection par collection. La taxonomie curée écrit ses catégories en anglais, certaines comme marqueurs internes (`TODO`), et la garde-robe ses emplacements sous le code Blizzard (`TWOHWEAPON`) : aucune ne doit atteindre un title ou un `h1` telle quelle. `keyFor()` rend une clé `seo.database.categories.*`, ou `database.slots.*` pour un emplacement ; une extension a le même libellé dans les trois collections, sous ses deux graphies (« Burning Crusade » et « The Burning Crusade »). Une catégorie absente de la table lève `UnknownCatalogCategoryException` : une catégorie d'une collection n'est pas prêtée à une autre. `isExpansion()` dit si une catégorie de montures, de mascottes ou de décorations est une extension plutôt qu'un thème, ce que l'introduction d'une liste formule différemment.

### `ObtainingSources`

Range les sources de la taxonomie curée, écrites en anglais et en quelque trois cents variantes, sous les façons d'obtenir d'`ObtainingSource`. Le rangement se fait par nom exact (« Vendor », « Raid Drop », « Inscription »), puis par préfixe (« Renown: … », « World Drop: … », « Trading Post … ») et par suffixe (« … Vendor », « … Renown », « … Quest »). Une source qui désigne un lieu, un mode de jeu ou rien du tout (« Undiscovered Sources ») n'est rangée nulle part : l'introduction la laisse de côté plutôt que de deviner. `main()` reçoit le nombre d'objets par source, additionne ceux d'une même façon et rend les `MAIN_SOURCES_LIMIT` (3) façons qui en apportent le plus, la plus fournie en tête, sans celles qui n'en apportent aucun. Un compte négatif lève une `InvalidArgumentException`.

---

### `ClientDating`

Date des identifiants par le premier client Retail qui les porte. Les archives de ce client commencent à la 7.3.5 : un identifiant déjà présent dans cette version ne dit rien de ce qui précède. Il passe alors par des `ArchivedElementLookup`, dans l'ordre où ils sont donnés, et reste `undecided` si aucun ne répond, jamais Legion par défaut.

- `ClassicPresence` cherche le premier client Classic qui porte l'élément lui-même (`ofIdentifier()`), son sort (`ofSpell()`) ou l'un de ses objets (`ofItems()`). Les clients Classic ont leur propre numérotation des montures, mascottes, recettes et apparences : leurs identifiants ne s'y comparent pas.
- `DeclaredExpansions` départage Draenor et Legion, qu'aucun client Classic ne couvre, par l'extension écrite sur l'objet (`ofItems()`, le plus ancien l'emporte) ou déduite de la catégorie (`ofCategories()`). Toute autre réponse est écartée. Une catégorie qui ne nomme aucune extension donne la preuve `silent_category`, distincte de `undecided` : un haut fait d'Ulduar, rangé dans une catégorie de Wrath, reste `undecided`. Blizzard écrit `-3` sur certains objets : cette valeur n'est pas une extension et ne compte pas.

### `ExpansionClassifier`

La seule règle de classement. `classify()` retient l'extension que prouve Blizzard, à défaut celle d'ATT, et tout le reste est non classé. Ni la zone, ni l'extension actuelle n'entrent dans la décision. `classifyRecipe()` donne à une recette l'extension de son palier de métier, quelle que soit son arrivée dans le jeu ; un palier non reconnu la laisse non classée, jamais en Classic. `arrival()` donne cette arrivée, de Blizzard ou à défaut d'ATT. Il y a désaccord quand les deux donnent une extension différente ; une preuve sans extension n'en crée jamais.

`classifyAchievement()` suit la même règle, sauf pour un haut fait dont la preuve est `silent_category` : ATT n'est alors retenu que si l'identifiant va dans le même sens. Une réponse Draenor ou Legion l'est toujours, une extension antérieure seulement pour un identifiant d'avant Draenor, une extension postérieure jamais, puisque le client de Legion porte déjà le haut fait. Sinon, `DraenorLegionOrder` décide et la source est `identifier_order` ; un identifiant d'avant Draenor reste non classé.

### `ElementOrigin`

Ce qui justifie l'extension d'un élément, tel que sa ligne le garde : la source (`blizzard`, `att`, `identifier_order`, `tier` ou `none`), la méthode, puis la version du client ou le patch d'ATT. Pour une recette, dont l'extension vient du palier, la méthode, la version et le patch datent l'arrivée dans le jeu, et `origin_tier_id` et `origin_arrival` s'y ajoutent, même quand le palier ne donne aucune extension. `columns()` rend les six colonnes `origin_*`.

### `DraenorLegionOrder`

Place un haut fait en Draenor ou en Legion d'après son seul identifiant, Legion à partir de 10398. `precedesDraenor()` écarte les identifiants jusqu'à 8795, le dernier du client de Pandaria : l'ordre n'en dit rien. `ExpansionClassifier` dit quand cet ordre décide ; ailleurs, c'est un point de comparaison pour le mainteneur.

### `IncompleteClientHistoryException`

Levée par `ClientHistory` quand aucun client d'une extension n'est fourni. `app:expansion-evidence-build` s'arrête sans écrire de fichier.

### `FavoriteLimitReachedException`

Levée par `CharacterFavoriteService` quand un utilisateur ajoute un favori alors qu'il a déjà atteint le maximum (`MAX_FAVORITES`, trois). `CharacterFavoriteController` la traduit en 422, avec le maximum dans la réponse.

### `BlizzardUnavailableException`

Levée par `CharacterProfileLookup` quand Blizzard répond 429. Elle porte le délai avant nouvel essai (`retryAfterSeconds()`), trente secondes par défaut (`DEFAULT_RETRY_AFTER_SECONDS`) quand Blizzard n'en donne pas d'exploitable. `CharacterController` la traduit en 503 avec l'en-tête `Retry-After`, et la journalise en avertissement : le personnage existe peut-être, une 404 le ferait désindexer.

### `CharacterNotFoundException`

Levée par `CharacterProfileLookup` quand Blizzard ne connaît pas le personnage, ou l'a déclaré introuvable dans le quart d'heure. `CharacterController` la traduit en 404 et la journalise au niveau information : elle ne remonte donc pas dans les erreurs récentes de `/admin/health`.

### `ImplausibleCharacterException`

Levée par `CharacterNamingRules` pour un royaume ou un nom qui ne peut pas exister. `CharacterController` la traduit en 404, page introuvable ou JSON, sans rien journaliser.

### `InvalidKeystoneDataException`

Levée par `ResilientKeystone` quand ses entrées ne décrivent pas une saison : aucun donjon, ou une clé de niveau négatif. `CharacterProfileService` n'appelle la règle que si Blizzard a rendu la rotation de la saison.

### `InvalidTaleboundCatalogueException`

Levée par `TaleboundProgress` pour un catalogue qui porte deux fois la même récompense, même type et même identifiant.

### `InvalidWeeklyActivityException`

Levée par `RaidDifficulty` pour une difficulté que Blizzard enverrait sans qu'elle soit connue, et par `GreatVault` pour une clé sous +2.

### `UnknownCatalogCategoryException`

Levée par `CatalogCategoryLabels` pour une catégorie ou un emplacement sans libellé. `CatalogCategoryLabeler` la rattrape et la journalise.
