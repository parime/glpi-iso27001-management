### Changed

- **Export du journal d'audit** (issue #1873) : les colonnes action, type d'élément, résultat et adresse contiennent le
  libellé affiché à l'écran, dans la langue de la personne. Les codes enregistrés (action, type d'élément, résultat)
  restent disponibles dans les trois dernières colonnes, les mêmes dans toutes les langues. L'ordre des autres colonnes
  ne change pas ; un script qui lisait les codes doit lire ces dernières colonnes.

### Fixed

- **Actions automatiques** (issue #1873) : les réglages (fuites de données, programmes de formation, sauvegardes,
  connecteurs, licences...) et les notifications citent l'action automatique par son libellé, plus par son nom interne.
  Dix actions qui n'avaient pas de libellé dans la liste de GLPI en ont un.
- **Journal d'audit** (issue #1873) : 16 actions (import d'un référentiel, décision déléguée, création d'un ticket...)
  et quatre types d'objet s'affichaient par leur code ; ils sont nommés, dans la liste comme dans le filtre.
- **Vulnérabilités du parc** (issue #1873) : la gravité donnée par Wazuh et, dans l'export CSV, la gravité et la source
  sont traduites ; leurs codes restent disponibles dans les deux dernières colonnes de l'export.
- **En-tête des PDF** (issue #1873) : un titre long, sur deux lignes, ne fait plus passer la date et le périmètre sous
  le filet.
- **Historique et fichier des réglages** (issue #1873) : un réglage sans nom connu s'affiche « Autre réglage » dans la
  langue de l'interface, au lieu d'un nom en anglais tiré de sa clé ; les réglages existants sont nommés.
