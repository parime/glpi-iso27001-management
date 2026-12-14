### Added

- **Norme RGPD désactivable** (issue #1531, deuxième partie). Quand le RGPD n'est pas coché dans
  les normes actives (onglet **Général** de la configuration du plugin), la rubrique « Vie privée
  (RGPD) » et ses écrans (registre des traitements, demandes des personnes concernées, violations de
  données, analyses d'impact, transferts hors EEE, sous-traitants ultérieurs) ne sont plus proposés :
  menu, onglets des autres fiches, recherches, « Mon espace » et liens des autres modules. Leurs
  pages répondent par un message clair qui nomme la norme et indique où l'activer (avec un lien vers
  le réglage pour qui peut le modifier). Le droit « Protection des données personnelles » n'est plus
  affiché dans l'onglet GRC Manager des profils, sans être modifié. Aucune donnée n'est supprimée :
  réactiver le RGPD retrouve tout. Le menu est recalculé aussitôt pour l'administrateur qui change
  le réglage, à la prochaine connexion pour les autres.
