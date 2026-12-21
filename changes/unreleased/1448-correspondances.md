### Added

- **Correspondances directes entre référentiels** (issue #1448, premier lot). Deux référentiels
  quelconques se relient désormais sans passer par l'Annexe A de l'ISO 27001 : par exemple ISO 9001
  et NIS2, NIS2 et le NIST CSF, ou un référentiel personnalisé et un référentiel intégré. Dans
  **Configuration > Plugins > GRC Manager**, onglet **Référentiels**, le cadre **Correspondances
  entre référentiels** importe une table de correspondance en CSV (une paire d'exigences par ligne :
  `source_code`, `target_code`, `relationship`, `comment`) avec analyse, lignes rejetées et
  confirmation avant tout enregistrement. Les codes sont vérifiés contre le catalogue du plugin
  quand il le connaît (« 5.1 » est lu « A.5.1 ») ; la relation suit les relations ensemblistes du
  NIST IR 8278 Rev.1 (équivalente, couverte par l'autre, couvre l'autre, recouvrement partiel,
  liée). La source et la licence de chaque table sont enregistrées, puisque les tables publiées
  (programme OLIR du NIST, table de l'ENISA pour le règlement d'exécution 2024/2690) ont leur
  propre licence ; aucune table n'est livrée avec le plugin. La nouvelle page **Réglementations >
  Correspondances entre référentiels** cherche les correspondances d'une exigence dans les deux sens
  et montre les paires de chaque table. Import et suppression sont journalisés.
