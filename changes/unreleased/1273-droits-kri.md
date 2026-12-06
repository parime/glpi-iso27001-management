### Security

- **Indicateurs de risque : droits natifs des sources globales** (issue #1273). La liste des KRI,
  son export, les cartes du tableau de bord et la fiche d'un risque montraient le nom et la dernière
  valeur d'un KRI de source globale (tests d'efficacité ou actions correctives en retard) à un profil
  qui n'avait pas le droit de lire ces données, alors que la fiche du KRI le lui refusait déjà. Tous
  ces écrans suivent désormais la même règle : droits natifs de la source, et pour une source par
  entité, tout le périmètre. Les KRI saisis à la main et ceux du registre des risques restent
  visibles avec le seul droit des registres sensibles. Règle décrite dans docs/ROLES.md.
