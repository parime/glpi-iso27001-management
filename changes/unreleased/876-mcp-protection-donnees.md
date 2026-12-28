### Added

- **Assistant IA (MCP) : noms de personnes masqués par défaut** (issue #876). L'assistant sait
  qu'un propriétaire, un auditeur ou un responsable est désigné, sans recevoir son nom. Une case
  « Donner les noms des personnes » du bloc Configuration > Connecteurs > Assistant IA (MCP) permet
  à un administrateur de les transmettre. **À savoir en mettant à jour** : un serveur déjà activé
  cesse d'envoyer ces noms tant que la case n'est pas cochée.
- **Assistant IA (MCP) : avertissement clair avant l'activation** : ce que lit un assistant en ligne
  part chez son fournisseur, un texte saisi dans une fiche peut cacher une instruction destinée à
  l'assistant, et la liste de ce qui n'est jamais transmis. Le tutoriel l'explique aussi.

### Security

- **Assistant IA (MCP) : les fiches issues d'une alerte interne ne sont plus transmises** (issue
  #876) : risques, incidents et leurs copies, non-conformités et documents de ces fiches, notes des
  tests de continuité liés, même après la suppression du signalement. L'écran et le tutoriel disent sur
  quoi repose ce tri et ses limites.
- **Assistant IA (MCP) : une famille de données décochée n'est plus citée par une autre** : nom d'un
  incident dans un test de continuité ou une non-conformité, fournisseur ou audit porteur d'une
  preuve, risques liés dans la fiche d'un fournisseur. Un réglage illisible n'expose plus aucune donnée.
- **Assistant IA (MCP) : chaque accès est tracé** dans Administration > Journaux, quel que soit le
  niveau de journalisation choisi dans GLPI, et la taille d'une réponse est plafonnée.
