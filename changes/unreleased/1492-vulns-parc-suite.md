### Fixed

- **Vulnérabilités du parc : enregistrements CVE par édition** (issue #1492, suite de #1292,
  mesure A.8.8). Les enregistrements CVE JSON 5 qui donnent l'éditeur à part et un produit par
  édition (TeamViewer « Full Client », « Host », « Quick Support », « Portable ») sont rapprochés
  par éditeur et produit ensemble ; les lignes réservées à macOS, Linux, Android ou iOS sont
  écartées quand l'enregistrement a des lignes Windows ; parmi plusieurs correctifs d'une même
  ligne de versions, le plus bas est gardé, et une ligne de maintenance qui a son propre correctif
  (15.64.12 face à 15.84.7) n'est plus déclarée touchée.
- **« Vérifier une CVE » ne rassure plus sans données de version** (issue #1492). « Aucun logiciel
  touché » (en vert) n'apparaît que si l'on connaît des versions touchées pour la CVE ; sinon un
  message orange indique « CVE connue, sans versions touchées pour l'instant » ou « CVE absente des
  données ». La page rappelle que « 0 CVE » ne veut pas dire « sûr ».

### Changed

- **Nouvelles CVE lues tout de suite** (issue #1492). Les enregistrements CVE découverts par la
  recherche du jour sont lus dans la même passe, les plus récents d'abord ; les relectures
  d'enregistrements déjà connus restent plafonnées.
