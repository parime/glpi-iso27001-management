### Added

- **État des services pour les utilisateurs pendant une panne** (issue #862, mesures A.5.24, A.5.26
  et A.5.30). Nouvel onglet **État des services** dans **Assistance > Crise et continuité** (groupe
  « Communiquer ») : pour chaque service affiché (processus métier de la BIA), un badge coloré
  **Opérationnel**, **Perturbé**, **Panne** ou **Maintenance**, un message court, l'heure et
  l'auteur du dernier changement, le **Problème GLPI** et l'incident de sécurité liés, et
  l'historique des changements d'état. Quand le Problème lié est résolu, la page **propose** de
  repasser le service en Opérationnel (rien n'est changé seul) ; les sondes Uptime Kuma liées au
  service suggèrent un état, la disponibilité Zabbix est affichée, sans jamais changer l'état sans
  confirmation. Les utilisateurs de l'interface simplifiée voient un **bandeau** sur leur page
  d'accueil, seulement pour les services de leurs entités qui ne sont pas opérationnels, avec le
  message « inutile d'ouvrir un ticket ». Réglages dans **Configuration > Plugins > GRC Manager**,
  onglet **Risques et incidents**, bloc **État des services** : activation (désactivée par défaut)
  et services affichés. L'onglet apparaît à la connexion suivante (menu gardé en session).
