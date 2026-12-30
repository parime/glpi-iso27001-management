### Added

- **Coûts cloud de FinOps** (issue #1992, mesures A.5.19, A.5.22 et A.5.23). Quand le plugin FinOps est
  actif et que son API de lecture des coûts est disponible, l'onglet **Sécurité** d'un fournisseur montre
  le coût des 12 derniers mois terminés et sa part dans la dépense importée ; l'onglet **Dépendances**
  d'un processus métier montre le coût des éléments liés, par fournisseur cloud, avec et sans les
  dépendances indirectes. Un montant par monnaie, jamais additionnés. Rien n'est copié dans GRC Manager,
  la criticité n'est pas modifiée, et rien ne change sans FinOps ou sans le droit de le lire.
