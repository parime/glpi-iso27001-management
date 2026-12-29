### Added

- **Supervision (NMS) : Centreon** (issue #1969, mesures A.8.16, A.8.6 et A.5.30). Nouveau type de NMS,
  lu **en lecture seule** par l'API REST v2 : hôtes, problèmes confirmés et maintenances des hôtes
  servent à la couverture, aux preuves et aux indicateurs, comme avec les autres outils. Un hôte
  UNREACHABLE n'est pas compté comme DOWN, un hôte PENDING est signalé « Pas encore vérifié », et une
  maintenance en cours ou prévue s'affiche avec ses dates. Un hôte qui correspond à plusieurs actifs est
  listé, sans rattachement automatique. La disponibilité reste estimée d'après les problèmes. Seuls
  quatre chemins de lecture peuvent être appelés ; le jeton est chiffré, lié à son serveur et jamais
  réaffiché.
