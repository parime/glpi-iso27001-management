### Added

- **Plusieurs actions par non-conformité** (issue #2060, article 10.2). Nouvel onglet « Actions » : type, responsable,
  échéance, statut et preuve de chaque action. Les textes « Correction », « Action corrective » et « Action préventive »
  déjà saisis deviennent des actions et restent sur la fiche.
- **Vérification de l'efficacité.** Date prévue, résultat attendu, personne qui vérifie, conclusion et commentaire.
  « Non efficace » rouvre la non-conformité ; les vérifications passées restent dans l'historique.
- Mon espace GRC liste les actions et les vérifications confiées à la personne. Un rappel part une fois par action en
  retard et par vérification à faire.
- Le rapport du stock des écarts (page, CSV, PDF) et le dossier de revue de direction comptent les vérifications qui ont
  jugé les actions non efficaces.
- Réglage « La personne responsable d'une action ne peut pas vérifier seule son efficacité » : coché sur une nouvelle
  installation, décoché si des non-conformités existent déjà.

### Changed

- Le statut « Vérifiée » demande une vérification efficace, avec la personne et un commentaire, et des actions
  terminées. Une non-conformité déjà vérifiée le reste. La date de vérification vient de cette vérification : elle ne se
  saisit plus.
- Une modification de non-conformité refusée garde ce qui a été saisi.
