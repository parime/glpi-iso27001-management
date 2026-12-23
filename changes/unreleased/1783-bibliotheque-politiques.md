### Added

- **« Mes politiques » : retrouver et relire les politiques reçues** (issue #1783, lot 1, mesures A.5.1
  et A.6.3). Nouvel onglet des préférences, juste après « Politiques à lire » (aussi dans l'interface
  simplifiée), et page `front/policylibrary.php` : la liste permanente des politiques approuvées que
  la personne a reçues par diffusion, dans leur version approuvée en vigueur, avec l'état de son
  accusé de lecture (confirmé le..., à confirmer, non confirmé). Lecture seule, sans aucun droit sur
  le plugin. Recherche par **code** et par **nom**, sans tenir compte de la casse ni des accents. Le
  public est appliqué avant la recherche : une politique qui n'est pas destinée à la personne
  n'apparaît ni dans les résultats, ni dans les compteurs, ni dans les suggestions. Une politique
  retirée (archivée) disparaît ; l'historique des accusés est conservé.
- **Code court d'une politique** (POL-SI-001), facultatif, saisi sur la fiche de la politique, unique
  par entité sans tenir compte de la casse, avec une colonne et un critère de recherche « Code ».
