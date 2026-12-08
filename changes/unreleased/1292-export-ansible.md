### Added

- **Vulnérabilités du parc : inventaire Ansible des postes à mettre à jour** (issue #1359, dernier
  point de #1292, mesure A.8.8). Le bouton « Inventaire Ansible » du cadre « Statut des versions
  installées » télécharge un inventaire au format INI de la documentation d'Ansible : un groupe par
  logiciel (`grc_update_<logiciel>_<n>`, nom valide selon les règles des noms de variables), avec
  les ordinateurs qui portent une version « à mettre à jour » ou « action requise », et le groupe
  parent `grc_updates`. Seul le nom GLPI de l'ordinateur est écrit ; un nom qui n'est pas un nom
  d'hôte valide est laissé de côté. L'export respecte la lecture des ordinateurs et les entités de
  la personne, et il est journalisé.
