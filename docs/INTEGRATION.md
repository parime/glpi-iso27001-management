[🇫🇷 Français](INTEGRATION.md) | [🇬🇧 English](INTEGRATION.en.md)

# Surface d'intégration pour les plugins tiers (lecture seule)

Cette page liste ce qu'un autre plugin GLPI peut lire dans GRC Manager sans dépendre de ses détails
internes : les classes, les droits à respecter, les champs et les valeurs d'énumération stables.
Elle répond à la demande de l'auteur du plugin ERM (issue #1634).

Un test de contrat, `tests/Integration/IntegrationSurfaceContractTest.php`, vérifie dans la CI que
chaque élément ci-dessous existe toujours et figure toujours sur cette page. Il échoue si l'un
d'eux change sans que la page soit mise à jour.

## Règles

1. **Passer par les classes et leurs droits, jamais par les tables.** Les noms de tables et de
   colonnes non listés ici sont des détails d'implémentation : ils peuvent changer à toute version.
2. **Lecture seule.** Aucun plugin tiers n'écrit dans les données de GRC Manager : ni `add()`,
   ni `update()`, ni `delete()`, ni requête SQL. GRC Manager n'offre aucun point d'entrée
   (page, API, webhook) par lequel un autre plugin écrirait dans ses données.
3. **Toujours dans une session GLPI.** Chaque lecture se fait pour l'utilisateur connecté, avec ses
   droits et ses entités. GRC Manager n'offre aucun point d'entrée sans session.
4. **Engagement.** Toute modification d'un élément de cette page (classe, méthode, droit, champ,
   valeur) est annoncée dans le `CHANGELOG.md`, rubrique « Changed » ou « Removed » de la version
   qui la contient.

## Détecter GRC Manager

```php
$grc = Plugin::isPluginActive('grcmanager')
    && class_exists(\GlpiPlugin\Grcmanager\Risk::class);
```

Si GRC Manager est absent ou si l'utilisateur n'a pas le droit, masquez simplement la section
correspondante de votre plugin.

## Classes lisibles

Espace de noms : `GlpiPlugin\Grcmanager\`. Toutes ces classes héritent de `CommonDBTM`.

| Classe | Contenu | Droit de la rubrique |
|---|---|---|
| `Risk` | Registre des risques (ISO 27001 6.1.2) | `plugin_grcmanager_risk` |
| `SupplierRisk` | Risques fournisseurs | `plugin_grcmanager_supplier` |
| `Control` | Mesures de sécurité (SoA) | `plugin_grcmanager_control` |
| `ControlTest` | Tests d'efficacité d'une mesure | `plugin_grcmanager_control` (suit la mesure) |
| `BusinessProcess` | Processus métier, BIA, objectifs de reprise | `plugin_grcmanager_continuity` |
| `BusinessProcessCategory` | Catégories de processus métier (intitulé GLPI, commun à toutes les entités) | `plugin_grcmanager_continuity` |
| `ComplianceObligation` | Obligations de conformité | `plugin_grcmanager_organisation` |
| `Objective` | Objectifs de sécurité (ISO 27001 6.2) | `plugin_grcmanager_improvement` |

Les noms de droits sont donnés pour information : ne les codez pas en dur. Demandez à la classe.

- **Droit sur la rubrique** : `Risk::canView()` (méthode statique), vrai si le profil actif peut lire
  la rubrique.
- **Droit sur un objet** : `$risk->can($id, READ)`. Ce contrôle réunit le droit de la rubrique et
  les entités de la session. `canViewItem()` seul ne vérifie que l'objet (entités), pas la rubrique :
  ne l'utilisez qu'après `canView()`.
- **Tests d'efficacité** : `$test->can($id, READ)` sur un `ControlTest` demande le droit des mesures
  et que la mesure du test soit visible.

### Champs stables

Lus dans `$item->fields` après le contrôle de droit sur l'objet.

| Classe | Champs |
|---|---|
| `Risk` | `id`, `entities_id`, `title`, `users_id`, `risk_level`, `residual_level` |
| `SupplierRisk` | `id`, `entities_id`, `title`, `suppliers_id`, `risk_level`, `users_id` |
| `Control` | `id`, `code`, `applicability`, `implementation_status` |
| `ControlTest` | `id`, `plugin_grcmanager_controls_id`, `test_date`, `result` |
| `BusinessProcess` | `id`, `entities_id`, `name`, `users_id`, `groups_id`, `businesscriticities_id`, `plugin_grcmanager_businessprocesscategories_id`, `mtpd_hours`, `rto_hours`, `rpo_hours` |
| `BusinessProcessCategory` | `id`, `name`, `comment` |
| `ComplianceObligation` | `id`, `entities_id`, `title` |
| `Objective` | `id`, `entities_id`, `title` |

### Méthodes de lecture

| Méthode | Retour | Contrôle à faire avant l'appel |
|---|---|---|
| `Control::getLinkedRisks(int $controlId)` | `[id du risque => titre]`, limité aux entités de la session | `(new Control())->can($controlId, READ)` et `Risk::canView()` |
| `ControlTest::getForControl(int $controlId)` | lignes des tests, du plus récent au plus ancien | `(new Control())->can($controlId, READ)` |
| `BackupCoverage::assetBackupStatus(CommonDBTM $item)` | état de couverture des sauvegardes de l'actif, ou `null` | aucun : la méthode applique elle-même les droits |
| `BackupCoverage::assetBackupRuns(CommonDBTM $item, int $limit = 200)` | exécutions de sauvegarde de l'actif, de la plus récente à la plus ancienne, ou `null` | aucun : la méthode applique elle-même les droits |

## Valeurs d'énumération stables

Seules les clés sont stables. Les libellés sont traduits et peuvent changer : ne les comparez pas.

- **Niveaux de risque** (`risk_level`, `residual_level` de `Risk` et `risk_level` de `SupplierRisk`) :
  `low`, `medium`, `high`, `critical`. Source : `Services\Risk\RiskScale::LEVELS` et les clés de
  `Risk::getRiskLevels()`. `residual_level` est vide tant que le risque résiduel n'est pas évalué.
- **Résultats de test** (`result` de `ControlTest`) : `effective`, `partial`, `ineffective`.
  Source : `Services\Control\ControlTestRules::RESULTS` et les clés de `ControlTest::getResults()`.
- **Applicabilité d'une mesure** (`applicability` de `Control`, depuis l'issue #1848) :
  `yes`, `no`, `partial`. Source : les clés de `Control::getApplicabilities()`.
- **État de mise en œuvre d'une mesure** (`implementation_status` de `Control`, depuis l'issue #1848) :
  `not_started`, `in_progress`, `implemented`, `verified`. Source : les clés de
  `Control::getImplementationStatuses()`.

## Applicabilité et mise en œuvre d'une mesure (SoA)

Après `$control->can($id, READ)` sur un `Control` (qui charge la mesure, comme
`$control->getFromDB($id)`), deux champs de `$control->fields` décrivent la ligne de la déclaration
d'applicabilité. Pour une liste, vérifiez `Control::canView()`, lisez les mesures avec les méthodes
de la classe (`find()`), puis gardez seulement celles pour lesquelles `can($id, READ)` est vrai.

`applicability` : la mesure est-elle retenue ?

| Valeur | Signification |
|---|---|
| `yes` | applicable : la mesure est retenue en entier (valeur par défaut d'une mesure jamais revue) |
| `partial` | partiellement applicable : une partie de la mesure est exclue, avec une justification |
| `no` | non applicable : la mesure est exclue de la SoA, avec une justification |

Une justification est obligatoire pour `partial` et `no` : la classe refuse l'enregistrement sans
elle. Ces deux valeurs comptent comme des exclusions (`Services\Control\SoaSelectionRules::isExclusion()`).

`implementation_status` : où en est la mise en œuvre ?

| Valeur | Signification |
|---|---|
| `not_started` | non commencée (valeur par défaut) |
| `in_progress` | en cours de mise en œuvre |
| `implemented` | mise en œuvre, sans preuve d'efficacité à jour |
| `verified` | mise en œuvre et vérifiée par le dernier test d'efficacité (`ControlTest`) |

GRC Manager fait évoluer seul `implemented` et `verified` : un test `effective` (validé s'il attend
une relecture) fait passer une mesure `implemented` à `verified` ; un test `partial` ou `ineffective`,
ou un test suivant en retard, la ramène à `implemented`. Une mesure `not_started` ou `in_progress`
ne change jamais d'état par un test.

Ainsi, une mesure `no` est « non applicable », alors qu'une mesure `yes` ou `partial` encore
`not_started` est applicable mais « non couverte ». Les deux champs sont indépendants : lisez
toujours les deux. Comme le reste de la page, tout changement de ces champs ou de ces valeurs est
annoncé dans le `CHANGELOG.md`.

## Continuité d'activité : RTO, RPO et DMIA d'un processus

Après `$process->can($id, READ)` sur un `BusinessProcess` :

- `mtpd_hours` : durée maximale d'interruption admissible (DMIA, en anglais MTPD) ;
- `rto_hours` : durée maximale de reprise (RTO) ;
- `rpo_hours` : perte de données maximale admissible (RPO).

Les trois valeurs sont des entiers en **heures**. `0` signifie « non défini ».

**Catégorie de processus** (depuis l'issue #1644) : `plugin_grcmanager_businessprocesscategories_id` est l'identifiant de la
`BusinessProcessCategory` du processus, `0` quand le processus n'a pas de catégorie. Lisez le nom
de la catégorie après `BusinessProcessCategory::canView()`, avec `$category->getFromDB($id)` ; les
catégories sont communes à toutes les entités. On peut aussi regrouper les processus par
`businesscriticities_id` (criticité métier, intitulé natif de GLPI `BusinessCriticity`) et
`groups_id` (service responsable, `Group` de GLPI).

## Couverture des sauvegardes d'un actif

`BackupCoverage::assetBackupStatus(CommonDBTM $item): ?array` renvoie l'état calculé par la page
« Couverture des sauvegardes », pour l'utilisateur connecté. La méthode renvoie `null` quand :

- la session n'a pas le droit de lecture de la rubrique des actifs (`plugin_grcmanager_asset`) ou
  ne voit pas les ordinateurs ;
- l'utilisateur ne voit pas cet actif (droit sur son type et entités de la session) ;
- aucun outil de sauvegarde n'a encore été importé, ou l'actif est hors du périmètre réglé.

Sinon, le tableau a toujours ces clés :

| Clé | Type | Valeurs |
|---|---|---|
| `status` | chaîne | `none` (aucune sauvegarde connue), `too_old` (dernière réussite plus ancienne que l'âge admis), `failed` (dernière tentative en échec, réussite précédente encore dans l'âge admis), `ok` |
| `rpo_met` | booléen | vrai si la dernière sauvegarde réussie est dans l'âge admis (`ok` ou `failed`) |
| `last_success` | chaîne ou `null` | date et heure de la dernière sauvegarde réussie (`Y-m-d H:i:s`) |
| `last_attempt` | chaîne ou `null` | date et heure de la dernière tentative |
| `last_result` | chaîne | `success`, `warning`, `failed`, `unknown` |
| `allowed_hours` | entier | âge admis, en heures |
| `limit_origin` | chaîne | origine de l'âge admis : `asset` (RPO de l'actif), `process` (RPO d'un processus métier), `default` (réglage par défaut) |
| `restore` | chaîne | dernier test de restauration : `recent`, `old`, `failed`, `never` |
| `restore_date` | chaîne ou `null` | date du dernier test de restauration (`Y-m-d`) |

Cette méthode ne donne que la dernière photographie connue. L'historique des exécutions se lit
avec `BackupCoverage::assetBackupRuns()` (ci-dessous) ; il ne change jamais cet état.

## Historique des exécutions de sauvegarde d'un actif

`BackupCoverage::assetBackupRuns(CommonDBTM $item, int $limit = 200): ?array` renvoie les
exécutions de sauvegarde connues de l'actif (ordinateur ou matériel réseau), de la plus récente à la
plus ancienne, au plus `$limit` (entre 1 et 200), dans les entités de la session. Chaque import
(fichier CSV, dossier surveillé, lecture de Veeam) ajoute ses exécutions ; rejouer le même export
n'ajoute rien. Les exécutions plus anciennes que la conservation réglée dans la configuration du
plugin (onglet Parc, 365 jours par défaut) sont effacées.

La méthode renvoie `null` quand la session ne peut pas voir la couverture des sauvegardes (mêmes
droits que `assetBackupStatus()`), quand l'utilisateur ne voit pas cet actif, ou pour un autre type
d'objet ; une liste vide quand aucune exécution n'est connue. Chaque exécution a toujours ces clés :

| Clé | Type | Valeurs |
|---|---|---|
| `date` | chaîne | date et heure de l'exécution (fin, ou seule date connue), `Y-m-d H:i:s` |
| `started_at` | chaîne ou `null` | début de l'exécution quand l'outil le donne |
| `duration_seconds` | entier ou `null` | durée, en secondes (donnée par l'outil, ou fin moins début) |
| `result` | chaîne | `success`, `warning`, `failed`, `unknown` |
| `size_bytes` | entier ou `null` | taille de la sauvegarde ou des données transférées, en octets, quand l'outil la donne |
| `source` | chaîne | outil de sauvegarde : `veeam`, `acronis`, `commvault`, `synology`, `proxmox`, `other` |
| `origin` | chaîne | mode de lecture : `csv` (import manuel), `folder` (dossier surveillé), `api` (connecteur Veeam) |
| `job` | chaîne | travail de sauvegarde, vide s'il est inconnu |

Une exécution lue dans Veeam vient d'un point de restauration : son résultat est `success`, sans
durée ni taille.

## Ce qui reste interne

Tout ce qui n'est pas sur cette page, notamment :

- les noms de tables et les tables de liaison (par exemple les liens mesures-risques : utilisez
  `Control::getLinkedRisks()`) ;
- les autres colonnes et les autres énumérations (statuts, traitements, catégories de risque) ;
- les lignes de `BackupCoverage::assetRow()`, `BackupCoverage::pageData()` et
  `BusinessProcessRecovery::forItem()`, faites pour l'affichage (libellés traduits, clés qui
  suivent l'écran) ;
- les noms de droits, donnés seulement pour information.

Besoin d'un autre élément ? Ouvrez une issue : s'il peut être lu sans risque dans le respect des
droits, il sera ajouté ici et au test de contrat.
