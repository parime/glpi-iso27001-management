### Changed

- **Longs rapports PDF en une à deux secondes** (issue #2042) : le registre des risques (3 000 risques), le registre
  des traitements et celui des procédures d'exploitation ne font plus attendre. Leur contenu et leur présentation
  restent les mêmes ; dans le registre des risques, les colonnes gardent la même largeur d'une page à l'autre.
- **Rappels planifiés : 100 rappels et tickets par passage au plus** (issue #2042) pour les preuves, les dérogations,
  les revues des risques fournisseurs et les échéances réglementaires des incidents. Au premier passage sur un registre
  déjà rempli, la suite est traitée aux passages suivants, les plus urgents d'abord, sans oubli ni doublon ; le journal
  de l'action automatique indique combien il en reste. Un rappel dont c'est le dernier jour n'est jamais remis.
- **Tâches quotidiennes plus légères** (issue #2042) : accusés de lecture, instantané du comité des risques et rappels
  des preuves lisent leurs données par lots.
