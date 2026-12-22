### Added

- **Lecture planifiée de Veeam** (issue #958). Dans Configuration > onglet **Connecteurs**, bloc
  Veeam, nouvelle partie **Lecture planifiée** : interrupteur « Lire Veeam automatiquement » et
  entité des résultats. L'action automatique `backupveeamread` (désactivée par défaut, une fois par
  jour, fréquence réglable dans Configuration > Actions automatiques) lit Veeam comme le bouton
  « Lire maintenant depuis Veeam », avec la même adresse, le même compte, la même révision de l'API
  et l'option « Ne pas passer par le proxy de GLPI » (#1735), puis remplace les résultats Veeam de
  l'entité choisie. Le bloc affiche le bilan du dernier passage (date, machines lues ou message
  d'erreur) ; le journal de l'action automatique ne reçoit qu'un code d'erreur. Le réglage exige,
  comme le dossier surveillé, le droit de modifier la configuration de GLPI.
