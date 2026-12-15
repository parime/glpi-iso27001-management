### Security

- **Indicateur « tests d'efficacité en retard » limité à son périmètre** (suite des issues #1585 et
  #1598). La source automatique d'indicateur de risque « tests d'efficacité en retard » compte
  désormais les tests en retard des mesures du périmètre de l'indicateur (son entité et ses
  sous-entités), et non plus celles des entités de la personne connectée ou de toutes les entités
  dans la tâche planifiée ; comme les autres sources mesurées par entité, l'indicateur n'est visible
  que par qui voit tout ce périmètre. La règle de retard reste celle de la carte du tableau de bord,
  qui ne change pas. Les valeurs déjà relevées ne sont pas recalculées.
