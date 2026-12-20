### Added

- **Profils de sauvegarde attendus par type d'actif** (issue #1646, mesure A.8.13, suite de #1637).
  Dans la configuration du plugin, onglet **Parc**, cadre **Profils de sauvegarde attendus par type
  d'actif**, chaque profil écrit la politique de sauvegarde d'une famille d'actifs (serveurs, postes,
  matériels réseau ou tous), éventuellement d'un type d'ordinateur de GLPI et des seuls actifs
  critiques : fréquence attendue des sauvegardes et des tests de restauration (vérifiées par GLPI),
  rétention, nombre de copies, copie hors site, hors ligne ou immuable et chiffrement (déclarés,
  affichés comme tels). Chaque actif suit le profil le plus précis qui le vise. La page **Couverture
  des sauvegardes** montre les profils, le nombre d'actifs conformes, en écart et sans profil, la
  liste des actifs en écart (sauvegarde moins fréquente que le profil, test de restauration absent,
  trop ancien ou en échec) et, sous l'état de chaque actif, un badge « conforme » ou ses écarts. Les
  profils et les écarts figurent dans la preuve de la mesure A.8.13. Rien ne change pour l'état
  principal des actifs, le taux de couverture ni l'indicateur de risque « Actifs critiques sans
  sauvegarde récente (%) », toujours calculés sur le RPO, ni pour `BackupCoverage::assetBackupStatus()`.
  Mêmes droits que les réglages des sauvegardes : rubrique Sécurité du parc et lecture des
  ordinateurs, modification de la rubrique pour enregistrer les profils.
