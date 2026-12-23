### Added

- **Couverture des sauvegardes : indicateur « dernière copie hors ligne »** (issue #1618, règle
  3-2-1). Colonne facultative `kind` (ou `type`, `copy`) dans les exports CSV et le dossier surveillé :
  `tape`, `bande`, `offline` ou `hors ligne` désignent une copie hors ligne (bande, support
  déconnecté), toute autre valeur une sauvegarde principale. Les copies hors ligne sont suivies à
  part et ne changent jamais l'état ni la date de la sauvegarde principale, le KRI « Actifs critiques
  sans sauvegarde récente », l'alerte des sauvegardes en retard, l'état de la vue Sécurité 360° ni
  l'historique des exécutions (qui reste celui des sauvegardes principales). Nouveau réglage
  « ancienneté maximale d'une copie hors ligne » (30 jours par défaut, `0` = désactivé) dans l'onglet
  Parc de la configuration. Dès qu'une copie hors ligne a été importée : colonne « Copie hors ligne » et filtre
  « Sans copie hors ligne récente » sur la page, badge « Actifs critiques avec une copie hors ligne
  récente : X / Y » dans la preuve des mesures A.8.13 et A.5.30, date de la dernière copie hors ligne
  dans la vue 360°. Les profils de sauvegarde attendus sont toujours calculés sur tous les actifs,
  filtre ou non. Le connecteur Veeam reste limité aux sauvegardes principales.

### Changed

- **Couverture des sauvegardes : un import ne remplace que les lignes des natures qu'il contient**
  (issue #1618). L'export des copies sur bande d'un outil n'efface plus ses sauvegardes principales,
  et inversement ; un fichier sans colonne `kind` remplace, comme avant, les sauvegardes principales
  de l'outil dans l'entité.
