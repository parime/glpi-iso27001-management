### Fixed

- **Indicateur « tests d'efficacité en retard » sur une sous-entité sans SoA propre** (issue #1607,
  suite de #1604). Une sous-entité qui ne tient pas sa propre déclaration d'applicabilité suit celle
  de sa mère la plus proche, comme l'évaluation héritée : l'indicateur posé sur elle compte
  désormais les tests en retard des mesures de cette SoA héritée, au lieu de relever un 0 rassurant.
  Seules les mesures récursives de la SoA héritée, donc visibles depuis la sous-entité, sont
  comptées. Si aucune mesure applicable n'est visible, l'indicateur ne relève rien (pas de donnée)
  plutôt que 0.
