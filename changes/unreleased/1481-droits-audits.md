### Added

- **Droits par rubrique : audits** (issue #1481, suite de #1478). Un nouveau droit « Audits » ouvre
  les audits, le programme d'audit, l'équipe d'audit, les demandes de preuves des auditeurs, les
  réponses et l'échantillonnage de certification, avec la carte « Audits par statut » du tableau de
  bord ; les constats de certification demandent en plus la lecture des non-conformités. Un profil
  qui n'a que ce droit ne voit que les audits. Les preuves des mesures (validités des preuves,
  dossiers de preuves, règles de couverture) suivent l'élément qui les porte et restent sous le
  droit commun. À la mise à jour, chaque profil reçoit pour ce droit la valeur de son droit commun
  « Gouvernance de la sécurité (SMSI) » : personne ne gagne ni ne perd un accès. Les personnes déjà
  connectées doivent se reconnecter.

### Security

- **Formations des auditeurs gardées par le droit du personnel** (issue #1481). Dans le programme
  d'audit, la qualification des auditeurs reste affichée, mais le détail de leurs formations
  (titres, dates, résultats) n'est montré qu'avec le droit « Personnel et sensibilisation ».
