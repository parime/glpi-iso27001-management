### Added

- **Droits par rubrique : rubrique « Audits et preuves »** (issue #1481, suite de #1478). Un nouveau
  droit « Audits et preuves » ouvre les audits, le programme d'audit, les demandes de preuves, les
  constats, réponses et échantillonnages de certification, les preuves, les dossiers de preuves,
  les règles de couverture et les sources de preuves, avec les cartes « Audits par statut » et
  « Preuves à renouveler » du tableau de bord. Un profil qui n'a que ce droit ne voit que cette
  rubrique du plugin. À la mise à jour, chaque profil reçoit pour ce droit la valeur de son droit
  commun « Gouvernance de la sécurité (SMSI) » : personne ne gagne ni ne perd un accès. Les
  personnes déjà connectées doivent se reconnecter.

### Security

- **Formations des auditeurs gardées par le droit du personnel** (issue #1481). Dans le programme
  d'audit, la qualification des auditeurs reste affichée, mais le détail de leurs formations
  (titres, dates, résultats) n'est montré qu'avec le droit « Personnel et sensibilisation ».
