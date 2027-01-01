### Added

- **Accessibilité : messages d'erreur, écrans étroits et infobulles** (issue #663). Un champ refusé porte son message,
  lu par les lecteurs d'écran ; les textes d'aide sont reliés à leur champ. À 320 px de large, les pages ne
  défilent plus dans les deux sens. L'explication d'un badge s'affiche aussi au clavier et se ferme avec Échap. La
  courbe de la simulation des pertes a un tableau de ses valeurs.

### Fixed

- **Pages publiques** (signalement anonyme, questionnaire et signalement d'un fournisseur, issue #663) : après un envoi
  refusé, le premier champ en cause reçoit le focus et chaque message renvoie à son champ ; les questions nomment leur
  groupe de champs.
- **Graphiques** (issue #663) : textes lisibles dans les palettes sombres, dessin ajusté à la largeur de l'écran.
- **Tableau QRQC** (issue #663) : l'état de chaque jour se lit aussi à une icône, pas seulement à sa couleur.
