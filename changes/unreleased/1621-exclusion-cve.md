### Added

- **Vulnérabilités du parc : exclure une CVE (faux positif) avec une justification** (issue #1621,
  mesure A.8.8). Sur la page des vulnérabilités du parc, « Exclure (faux positif) » sous une CVE
  ouvre un court formulaire : motif à choisir (version non touchée, autre système d'exploitation,
  correctif rétroporté, composant absent, CVE d'un autre produit ou rejetée, risque accepté),
  justification écrite obligatoire et date de réexamen facultative. L'exclusion vaut pour ce
  logiciel du catalogue, cette CVE et une entité : l'entité active de la personne (au choix parmi
  ses entités actives dans le formulaire libre), avec ses sous-entités si elle le coche et que son
  profil le permet ; elle ne retire la CVE que des machines de ce périmètre. Le filtre « Exclues »
  ne montre que les exclusions des entités visibles, et seule une personne qui a accès à l'entité
  d'une exclusion peut l'annuler. La CVE ne compte plus dans les indicateurs, les rapports, le
  classement des machines, l'onglet « Vulnérabilités » des actifs ni les tickets automatiques ; la
  synchronisation NVD garde l'exclusion. Le filtre « Exclues » montre l'historique (entité,
  motif, justification, auteur, date, réexamen, état), permet d'exclure une CVE qui n'est pas dans les
  premières lignes et d'annuler une exclusion : la CVE compte de nouveau, la ligne reste dans
  l'historique. À la date de réexamen, l'exclusion cesse d'agir et la CVE revient. Création et
  annulation demandent le droit de modifier les vulnérabilités du parc et sont inscrites au
  journal d'audit. Une vraie vulnérabilité acceptée pour un temps reste du ressort des dérogations.
