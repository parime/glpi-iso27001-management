### Fixed

- **Liens directs vers un onglet** (issue #1317). Un lien qui ouvre une fiche du plugin sur un
  onglet précis (notification, tableau de bord, mon espace, liens entre fiches : « Trajectoire
  projetée » d'un risque, « Grille d'audit », « Tests d'efficacité » d'une mesure...) ouvrait
  l'onglet principal de la fiche. Il ouvre désormais l'onglet demandé, sous GLPI 11 et 12. Tous
  les liens vers un onglet passent par un utilitaire commun ; deux liens qui nommaient mal leur
  onglet sont corrigés : « Voir l'impact » des points de défaillance uniques et l'onglet des vulnérabilités
  d'une machine depuis la liste des machines touchées par une vulnérabilité.
