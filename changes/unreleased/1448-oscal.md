### Added

- **Import des tables de correspondance OSCAL** (issue #1448, dernier lot). Le cadre
  **Correspondances entre référentiels** (onglet **Référentiels** de la configuration) accepte, en
  plus du CSV, une table publiée au format OSCAL Control Mapping du NIST (objet
  `mapping-collection`, fichier JSON, XML ou YAML de 2 Mo au plus). Le fichier est d'abord contrôlé
  avec le schéma officiel OSCAL 1.2.3, joint au plugin : rien n'est retenu d'un fichier non
  conforme. Les relations `equal-to` et `equivalent-to`, `subset-of`, `superset-of` et
  `intersects-with` deviennent les relations du plugin ; une entrée à plusieurs sources ou cibles
  donne une paire par combinaison. Les mesures d'un référentiel importé d'un catalogue OSCAL sont
  reconnues par leur identifiant OSCAL (`ac-2.1` pour `AC-02(01)`). Les entrées `no-relationship`,
  les parties de texte (`statement`) et les relations d'un autre vocabulaire sont rejetées avec leur
  raison, comme les lignes d'un CSV. Lecture sûre : déclarations DOCTYPE et entités XML refusées,
  aucun accès réseau, et les adresses des catalogues citées dans le fichier ne sont jamais ouvertes.
  Mêmes droits que l'import CSV, même analyse avant confirmation, import journalisé.
