### Added

- **Échecs de sauvegarde par machine depuis Veeam** (issue #958). La lecture de Veeam Backup &
  Replication lit aussi les sessions de tâche de sauvegarde des mêmes jours (`GET
  /api/v1/taskSessions`, rôle Backup Viewer suffisant) : chaque machine prend le résultat de sa
  dernière session (réussite, avertissement ou échec) et non plus seulement sa dernière sauvegarde
  réussie, si bien qu'une machine dont la dernière sauvegarde a échoué apparaît « en échec » même
  quand un point de restauration plus ancien existe encore. Chaque session terminée devient une
  exécution de l'historique, avec son début, sa durée et la taille transférée. Les sessions en
  cours sont ignorées. Si le serveur ne donne pas les sessions de tâche (droits, révision), la
  lecture se fait comme avant à partir des seuls points de restauration.
