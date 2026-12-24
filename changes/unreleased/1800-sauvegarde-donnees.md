### Added

- **Sauvegarde des données avant la désinstallation et avant chaque mise à jour, avec
  restauration** (issue #1800). Avant la désinstallation, toutes les tables du plugin et ses lignes
  dans les tables de GLPI (réglages, droits des profils, notes, liens, historique, règles) sont
  exportées dans `files/_plugins/grcmanager/backups/` (JSON Lines compressé) ; si l'export échoue,
  la désinstallation est refusée avec un message et rien n'est effacé. Avant chaque migration, la
  structure de chaque table du plugin est notée et le contenu des tables non vides est copié dans
  des tables `grcbak_*` ; une seule copie est gardée, jamais écrasée par un nouvel essai après un
  échec. Nouvelles commandes console, en simulation par
  défaut (`--apply` pour écrire) : `plugins:grcmanager:backup:export`,
  `plugins:grcmanager:backup:restore` et `plugins:grcmanager:backup:rollback`. Les secrets chiffrés
  par la clé de GLPI restent chiffrés dans l'export. Procédure SQL de retour arrière quand le plugin
  ne s'active plus, données personnelles et conservation : `docs/DATA_BACKUP.md`.
