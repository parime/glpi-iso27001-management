### Added

- **Activité d'un compte** (issue #1823, ISO/IEC 27001 A.8.15 et A.5.28). Nouvel onglet de
  **Assistance > Incidents de sécurité**, réservé au droit des registres sensibles : ce qu'un compte
  a fait dans GLPI sur une période (30 jours par défaut, 366 au plus), lu tel quel dans l'historique
  natif des éléments (`glpi_logs`), le journal des événements du cœur (`glpi_events` : connexions
  réussies et refusées, prises d'identité) et les téléchargements notés par le plugin, sans copie ni
  réécriture. Filtres par compte, période, type d'élément et type d'action ; pagination par source.
  Une ligne n'est détaillée qu'avec la lecture de l'élément (et le droit GLPI « Historique » ou
  « Journaux du système », comme dans le cœur) : les autres, d'une autre entité notamment, sont
  comptées sans être nommées. Le compte examiné doit être lisible (droit Utilisateurs, entités).
  Chaque consultation est inscrite au journal d'audit de sécurité.
- **Joindre à l'incident** : l'extrait figé (CSV et PDF portant l'empreinte SHA-256 du CSV) est joint
  à l'incident de sécurité, inscrit au registre des preuves (« Intégrité et preuves ») et réservé aux
  lecteurs de l'incident ; l'ajout est noté dans l'historique de l'incident et le journal d'audit.
- **Téléchargement de tous les documents** (facultatif, désactivé par défaut) : configuration,
  onglet Général. Même mécanisme que les documents restreints (`Hooks::ITEM_CAN` sur `Document`
  pendant `front/document.send.php`, noté si le fichier est parti) ; durée de conservation réglable
  (365 jours par défaut, 0 à 3650), tâche quotidienne `documentdownloadretention`, comptes
  techniques exclus, entrées d'un utilisateur purgé supprimées.
