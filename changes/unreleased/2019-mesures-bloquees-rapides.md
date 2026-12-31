### Added

- **Nombre de blocages dans le titre de l'onglet « Ce qui bloque cette mesure »** (issue #2019). Il est
  calculé à chaque ouverture de la fiche avec les droits et les entités de la personne : c'est
  exactement le nombre de blocages que l'onglet lui montre. Il suit la préférence GLPI des compteurs
  dans les onglets.

### Changed

- **Mesures bloquées et contrôles de cohérence plus rapides** (issue #2019). Les preuves, leurs éléments
  et leurs documents sont lus en une fois au lieu d'une dizaine de requêtes par preuve. La préparation
  à la certification, le tableau de bord et le dossier de revue de direction, qui utilisent le même
  calcul, en profitent aussi. Les résultats affichés ne changent pas.
