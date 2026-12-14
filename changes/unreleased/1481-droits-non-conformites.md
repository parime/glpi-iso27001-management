### Added

- **Droits par rubrique : non-conformités et amélioration** (issue #1481, suite de #1478). Un
  nouveau droit « Non-conformités et amélioration » ouvre les non-conformités et leurs actions
  correctives, le stock d'écarts, les objectifs de sécurité et leurs mesures, les revues de
  direction et leurs actions, avec les cartes « Non-conformités ouvertes », « Actions correctives en
  retard », « Objectifs par statut » et « Revues de direction par statut » du tableau de bord. Un
  profil qui n'a que ce droit ne voit que cette rubrique. Créer une non-conformité depuis un test de
  mesure, un audit, une liste de contrôle ou un exercice demande désormais ce droit. À la mise à
  jour, chaque profil reçoit pour ce droit la valeur de son droit commun « Gouvernance de la
  sécurité (SMSI) » : personne ne gagne ni ne perd un accès. Les personnes déjà connectées doivent
  se reconnecter.

### Security

- **Non-conformités affichées ailleurs gardées par le droit de leur rubrique** (issue #1481). Les
  constats d'un audit (rapport PDF de l'audit), les constats rattachés aux listes de
  contrôle, aux contrôles de sécurité physique et à l'audit de l'Active Directory, les actions du
  retour d'expérience d'un incident et la colonne « Non-conformité » de la recherche des tests de
  mesures ne sont plus montrés sans le droit « Non-conformités et amélioration ». L'espace de
  l'auditeur externe garde les constats de l'audit qui lui est ouvert.
