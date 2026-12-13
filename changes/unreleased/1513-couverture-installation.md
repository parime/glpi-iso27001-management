### Changed

- **Qualité du code : tests de la mise à jour et des déclarations du plugin** (issue #1513).
  L'installation rejouée sur une base déjà installée, comme lors d'une mise à jour, est vérifiée :
  rien n'est dupliqué (droits, notifications, colonnes des listes, tâches planifiées, catalogue des
  mesures et des exigences), rien de ce que l'organisation a saisi n'est écrasé. Un garde-fou liste
  les seules pages ouvertes sans session, chacune protégée par son propre jeton, et vérifie que
  chaque crochet déclaré mène à du code existant. Aucun changement de comportement du plugin.
