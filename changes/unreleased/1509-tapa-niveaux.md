### Added

- **Niveaux des exigences d'un référentiel personnalisé** (issue #1509). Le fichier importé peut avoir
  une colonne facultative « levels » (aussi « niveaux », « niveau », « level ») : niveaux auxquels
  s'applique chaque exigence, par exemple « A B » pour TAPA FSR ; vide, l'exigence s'applique à tous
  les niveaux. Un niveau invalide rejette la ligne avec un message ; un fichier sans cette colonne
  garde les niveaux déjà importés. Les niveaux s'affichent sur chaque exigence, et l'onglet TAPA FSR
  d'un site ne compte que les exigences de son niveau visé.
