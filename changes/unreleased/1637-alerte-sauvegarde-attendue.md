### Added

- **Alerte quand une sauvegarde attendue n'arrive pas** (issue #1637, mesure A.8.13). Dans la
  configuration du plugin, onglet **Parc**, cadre **Alerte quand une sauvegarde attendue n'arrive
  pas** (sous les profils de sauvegarde attendus de #1646), un interrupteur active l'action
  automatique `backupalert` (toutes les heures, désactivée par défaut). Elle compare la dernière
  sauvegarde réussie connue de chaque actif à l'intervalle maximal de son profil et envoie la
  notification GLPI « Expected backup missing » (une par entité, liste des actifs en retard ou sans
  sauvegarde réussie connue, lien vers la couverture des sauvegardes). Destinataires réglables dans
  la notification (groupe RSSI par défaut, profils, groupes, utilisateurs), chacun devant lire la
  rubrique Sécurité du parc et les ordinateurs de l'entité. Un retard n'est signalé qu'une fois pour
  une même dernière sauvegarde réussie ; il l'est de nouveau seulement s'il se résout puis revient.
  Les actifs sans profil ne sont pas surveillés. Aucune sauvegarde lancée, rien de modifié, aucun
  point d'entrée public ni sans session. Lecture interne `BackupCoverage::rowsForPerimeter()`.
