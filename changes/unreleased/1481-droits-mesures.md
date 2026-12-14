### Added

- **Droits par rubrique : mesures de sécurité (SoA)** (issue #1481, suite de #1478). Un nouveau
  droit « Mesures de sécurité » ouvre les mesures de l'Annexe A, le cadrage et les versions de la
  déclaration d'applicabilité, les tests et les blocages des mesures, les dérogations, les preuves
  des mesures (dossiers de preuves, règles de couverture, sources de preuves), l'export OSCAL et le
  registre d'informations DORA, avec les cartes de la SoA, des preuves à renouveler et des tests en
  retard du tableau de bord. Un profil qui n'a que ce droit ne voit que cette rubrique (et la page
  des référentiels, qui suit encore le droit des mesures jusqu'au lot « Réglementations »). À la
  mise à jour, chaque profil reçoit pour ce droit la valeur de son droit commun « Gouvernance de
  la sécurité (SMSI) » : personne ne gagne ni ne perd un accès. Les personnes déjà connectées
  doivent se reconnecter.

### Fixed

- **Profils prêts à l'emploi des risques** (issue #1481). Le profil « GRC - Gestionnaire des
  risques » et les autres profils prêts à l'emploi créés depuis la configuration reçoivent de nouveau la lecture de tout le SMSI : la lecture des rubriques sorties du droit
  commun (personnel, audits, non-conformités, politiques, mesures) leur est donnée avec celle du
  droit commun.
