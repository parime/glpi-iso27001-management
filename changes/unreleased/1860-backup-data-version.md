### Added

- **Liste des sauvegardes avec la version de leurs données** (issue #1860, report du modèle de plugin). Nouvelle commande `php bin/console plugins:grcmanager:backup:list`, en lecture seule : version des données installées, fichiers d'export et copie des tables d'avant la dernière migration, avec les colonnes « Version des données » et « Avant la mise à jour vers ». L'en-tête des nouveaux fichiers d'export porte la version des données (`data_version`) à côté de celle du plugin qui l'a écrit.

### Fixed

- **Version des données après un retour arrière ou une mise à jour non lancée** (issue #1860). GLPI inscrit la nouvelle version du plugin avant la migration : le plugin garde désormais lui-même la version de ses données (réglage réservé `plugin:grcmanager:backup`, noté à chaque installation, restauration et retour arrière, retiré à la désinstallation). Après `backup:rollback --apply`, la mise à jour suivante part de la version d'avant la migration annulée, et non plus de sa version cible. La restauration compare la version des données du fichier : un export fait alors que la mise à jour n'avait pas été lancée n'est plus restauré sans avertissement sur un schéma plus récent.
