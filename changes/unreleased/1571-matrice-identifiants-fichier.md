### Fixed

- **Tests de sécurité : matrice d'accès** : les identifiants du jeu de données passent par un
  fichier et non plus en argument ; leur taille dépassait la limite d'un argument sous Linux
  (« Argument list too long »), ce qui arrêtait la matrice dans la CI (#1571). Les étapes xss et edit
  reçoivent les identifiants sans les listes de pages par rubrique, lues seulement par la matrice.
