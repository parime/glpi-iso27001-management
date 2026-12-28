### Changed

- **Import OSCAL des grands catalogues** (issue #1873). Un catalogue OSCAL peut maintenant peser
  jusqu'à 16 Mo (8 Mo en YAML) au lieu de 2 Mo : le catalogue SP 800-53 du NIST (10 Mo en JSON)
  passe en entier. Taille réelle, profondeur et nombre d'éléments sont contrôlés avant la lecture ;
  2 000 exigences au plus, comme avant. La limite d'un CSV reste de 2 Mo. Si le serveur accepte
  moins que cela, l'écran l'indique et nomme les réglages PHP à relever.
- **Import d'un référentiel en une fois** (issue #1873), quel que soit son format : plus rapide pour
  un grand catalogue, et une erreur en cours de route ne laisse plus un référentiel à moitié importé.
- **Paramètres des catalogues OSCAL lisibles** (issue #1873). Un paramètre cité dans un thème, un
  intitulé ou un texte est remplacé par sa valeur, sinon par son libellé ou ses choix entre
  crochets, au lieu du marqueur `{{ insert: param, … }}`. Pour un catalogue déjà importé,
  « Nouvelle version » avec le même fichier corrige les textes, sans toucher aux statuts.
