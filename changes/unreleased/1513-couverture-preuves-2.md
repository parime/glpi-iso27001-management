### Fixed

- **Tableau de bord : chiffres limités aux entités de la session** (issue #1513). Les cartes « taux
  de réalisation des formations », « taux de réussite des formations évaluées », « politiques à
  revoir » et « politiques par statut » comptaient aussi les formations et les politiques des autres
  entités. Elles ne comptent plus que celles des entités de la session, comme les autres cartes.

### Changed

- **Qualité du code : tests des preuves et tableaux de bord, suite** (issue #1513). Nouveaux tests
  d'intégration des cartes du tableau de bord par entité, des règles du contrôle de cohérence
  (exclusion mal justifiée, action en retard, dérogation ou preuve expirée, profil sans droit), de
  l'onglet et de la page des nomenclatures SBOM et VEX, du suivi de la sensibilisation Mantra
  (entités, droit des données sensibles, tâche automatique) et des sources « protection des postes »
  et « journalisation » de la vue Sécurité 360°.
