### Added

- **Journal de consultation des politiques : conservation limitée** (issue #1826, RGPD). Les
  entrées d'un utilisateur sont supprimées quand il est purgé de GLPI. Une durée de conservation,
  réglable dans la configuration du plugin (onglet Personnes, bloc des types de politiques de
  « Mes politiques »), vaut 365 jours par défaut, entre 0 (sans limite) et 3650 jours ; la tâche
  automatique quotidienne `policyconsultationretention` supprime les entrées plus anciennes.
