### Added

- **Historique des exécutions de sauvegarde** (issue #1637, mesures A.8.13 et A.5.30). Chaque
  import de la couverture des sauvegardes (fichier CSV, dossier surveillé, lecture de Veeam) garde
  désormais, en plus de la dernière photographie, une ligne par exécution : date, début, durée et
  taille quand l'outil les donne, résultat, outil et travail. Rejouer le même export n'ajoute rien.
  Le lien « Historique des exécutions » de chaque actif ouvre la liste chronologique, avec le
  résultat en badge de couleur ; la vue Sécurité 360° y mène aussi. L'état de l'actif et
  l'indicateur de risque restent calculés sur la dernière photographie. Conservation réglable dans
  la configuration du plugin (onglet Parc, 365 jours par défaut), purge après chaque import et par
  l'action automatique `backupcoverageimport`. Mêmes droits que la page.
- **Surface d'intégration** : nouvelle lecture stable `BackupCoverage::assetBackupRuns()`
  (exécutions d'un actif, droits appliqués par la méthode), documentée dans `docs/INTEGRATION.md`
  et couverte par le test de contrat.
