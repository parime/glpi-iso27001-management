### Security

- **Droit dédié au signalement de risques en libre-service** (issue #1511, contribution de
  kenllyacosta, mesure A.5.15). « Mes signalements de risques » (page, onglet des préférences,
  entrée du menu simplifié, liens de « Mon espace » et des demandes de preuves) suit un droit de
  profil distinct du registre des risques : lecture pour ouvrir la page et suivre ses signalements,
  création pour en envoyer un. À la création du droit, à l'installation comme à la mise à jour,
  chaque profil existant, interface simplifiée comprise, reçoit lecture et création : personne ne
  perd l'accès. L'administrateur le retire ensuite aux profils à exclure, dans l'onglet
  GRC Manager du profil (désormais proposé aussi aux profils de l'interface simplifiée, pour ce
  seul droit) ; une mise à jour ne revient jamais sur ce réglage. Un profil créé plus tard n'a pas
  le droit tant qu'on ne le lui donne pas. Chacun voit toujours ses propres signalements, quelle que
  soit l'entité active ; le périmètre des entités reste celui de GLPI.

### Fixed

- **Plugin désactivé après une réinstallation** (issue #1511). Une requête de GLPI (tâche
  planifiée) qui démarrait entre la désinstallation et la réinstallation du plugin lisait la table
  de configuration des incidents de sécurité, absente à ce moment : l'erreur faisait désactiver le
  plugin. Les menus reprennent désormais les réglages par défaut tant que la table n'existe pas.
