### Added

- **Liste des actions de traitement des risques** (issue #1198, clauses 6.1.3 et 8.3), dans
  « Risques » (groupe « Registre ») : toutes les actions des plans de traitement de vos entités, avec
  leur risque, leur responsable, leur échéance et leur statut, filtrables comme toute liste de GLPI.
  Lecture seule : une action s'ouvre sur la fiche de son risque, où elle se modifie. Le chiffre
  « Actions de traitement en retard » du tableau de bord y mène, filtré sur les actions en retard.
- **Rapport au comité des risques : chiffres cliquables** (issue #1198, clause 9.3). Pour le
  trimestre en cours, chaque chiffre (risques ouverts, par niveau, identifiés pendant le trimestre,
  actions en retard, cases de la carte des risques, pour les risques SI comme pour les risques
  fournisseurs) ouvre la liste exacte qu'il compte, limitée à l'entité du rapport et à ses
  sous-entités. Il faut pour cela afficher l'entité active avec ses sous-entités (le rapport le
  rappelle sinon). Le nom de chaque KRI ouvre sa fiche.

### Fixed

- **Tableau de bord des risques : chaque chiffre ouvre la liste exacte qu'il compte** (issue #1198).
  « Risques ouverts au-dessus de l'appétence » et « au-delà de la tolérance » mènent à la liste de la
  page d'appétence (réduite aux risques au-delà de la tolérance pour le second) ; « KRI au rouge » ne
  liste plus que les KRI actifs, comme le chiffre ; « Fournisseurs avec au moins un risque élevé ou
  critique ouvert » ouvre la liste de ces fournisseurs ; « Plans terminés sans atteindre la cible »,
  « Acceptations de risque à renouveler » et « Risques sous-estimés d'après l'historique des pertes »
  ouvrent la liste de ces risques au lieu du registre entier.
