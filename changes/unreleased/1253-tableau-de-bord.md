### Fixed

- Tableaux de bord : après la mise à jour 2.93.0, le tableau de bord GRC pouvait ne plus s'afficher du tout. Une carte modifiée depuis l'écran natif (type de graphique, couleur) reçoit un nouvel identifiant ; la mise à jour remettait la carte d'origine par-dessus et GLPI refusait d'afficher la grille. La carte modifiée est maintenant reconnue, le doublon laissé par la 2.93.0 est retiré, une nouvelle carte ne se pose jamais sur une autre et la grille s'agrandit si besoin (#1253).
