### Added

- **Surface d'intégration pour les plugins tiers** (issue #1634). Nouvelle page
  [docs/INTEGRATION.md](docs/INTEGRATION.md) (en anglais : docs/INTEGRATION.en.md) : ce qu'un autre
  plugin GLPI peut lire dans GRC Manager, en lecture seule et dans la session de l'utilisateur
  (classes `Risk`, `SupplierRisk`, `Control`, `ControlTest`, `BusinessProcess`,
  `ComplianceObligation`, `Objective`, leurs droits, leurs champs stables, dont le RTO, le RPO et la
  DMIA des processus, et les valeurs des niveaux de risque et des résultats de test). Toute
  modification de cette surface sera annoncée dans le CHANGELOG. Un test de contrat vérifie dans la
  CI que la page et le code restent d'accord.
- **Couverture des sauvegardes d'un actif en lecture** : nouvelle méthode
  `BackupCoverage::assetBackupStatus()`, qui renvoie l'état de sauvegarde d'un actif (dernière
  réussite, dernier résultat, RPO respecté ou non, dernier test de restauration) en appliquant les
  droits de la session, ou rien si l'utilisateur ne voit pas l'actif.
