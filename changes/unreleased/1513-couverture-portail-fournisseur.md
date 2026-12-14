### Changed

- **Qualité du code : tests du portail fournisseur et du questionnaire par fichier** (issue #1513).
  Nouveaux tests d'intégration du lien sécurisé (jeton gardé par son empreinte et montré une seule
  fois, révocation, limitation de débit, envois comptés, brouillons relus avant d'entrer dans
  l'évaluation, pièces rangées sous un nom aléatoire contrôlé) et de l'échange du questionnaire par
  fichier CSV (fichier d'une autre évaluation refusé, formules neutralisées, rien sur une évaluation
  terminée, onglets fermés hors du périmètre). Aucun changement de comportement du plugin.
