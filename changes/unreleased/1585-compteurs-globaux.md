### Security

- **Compteurs limités à ce que la personne peut voir** (issue #1585, suite du contrôle des droits).
  La source automatique d'indicateur de risque « actions correctives en retard » compte désormais
  les non-conformités du périmètre de l'indicateur (son entité et ses sous-entités), et non plus
  celles de toutes les entités ; comme les autres sources mesurées par entité, l'indicateur n'est
  visible que par qui voit tout ce périmètre. Les valeurs déjà relevées ne sont pas recalculées.
  Dans les contrôles de cohérence du SMSI, le total de chaque règle (et donc le score et la
  tendance mensuelle) ne compte plus que les éléments que la personne peut lire.
