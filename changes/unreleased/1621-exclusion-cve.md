### Added

- **Vulnérabilités du parc : exclure une CVE (faux positif) avec une justification** (issue #1621,
  mesure A.8.8). Sur la page des vulnérabilités du parc, « Exclure (faux positif) » sous une CVE
  ouvre un court formulaire : motif à choisir (version non touchée, autre système d'exploitation,
  correctif rétroporté, composant absent, CVE d'un autre produit ou rejetée, risque accepté),
  justification écrite obligatoire et date de réexamen facultative. L'exclusion vaut pour ce
  logiciel du catalogue et cette CVE. La CVE ne compte plus dans les indicateurs, les rapports, le
  classement des machines, l'onglet « Vulnérabilités » des actifs ni les tickets automatiques ; la
  synchronisation NVD garde l'exclusion. Le filtre « Exclues » montre l'historique complet (motif,
  justification, auteur, date, réexamen, état), permet d'exclure une CVE qui n'est pas dans les
  premières lignes et d'annuler une exclusion : la CVE compte de nouveau, la ligne reste dans
  l'historique. À la date de réexamen, l'exclusion cesse d'agir et la CVE revient. Création et
  annulation demandent le droit de modifier les vulnérabilités du parc et sont inscrites au
  journal d'audit. Une vraie vulnérabilité acceptée pour un temps reste du ressort des dérogations.
