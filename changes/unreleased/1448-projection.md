### Added

- **Projection d'une évaluation sur un autre référentiel** (issue #1448, deuxième lot). La page
  **Réglementations > Correspondances entre référentiels** montre ce que donne l'évaluation d'un
  référentiel pour un autre, à travers les tables de correspondance importées et sans passer par
  l'Annexe A : par exemple l'état des mesures ISO 27001 de la Déclaration d'applicabilité projeté sur
  NIS2 ou sur un référentiel de groupe. Pour chaque exigence cible : le niveau déduit (satisfaite,
  partiellement satisfaite, non satisfaite, non applicable, non évaluée dans la source), l'état de
  preuve, les exigences source dont il vient avec leur relation et leur table, et les exigences
  **sans correspondance**. Règle prudente : une exigence n'est satisfaite que si une exigence source
  qui la couvre entièrement (équivalente ou plus large) est mise en œuvre. Sources possibles : ISO
  27001 et les référentiels personnalisés, les seuls dont le plugin tient une évaluation propre.
  Quand la cible est un référentiel personnalisé, les niveaux déduits se recopient **sur clic** dans
  les exigences pas encore évaluées (jamais d'écrasement), avec un commentaire qui cite la source ;
  la copie est inscrite au journal d'audit.
