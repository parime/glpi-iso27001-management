### Added

- **Formations : confidentialité des résultats** (issue #1426, RGPD et mesure A.6.3).
  - **Seuil minimal de répondants**, réglable dans Configuration > Plugins > GRC Manager, onglet
    « Personnes et politiques » (5 par défaut, de 1 à 100). En dessous, les taux de réussite d'une
    session, d'une formation ou d'un cycle et les statistiques par question sont remplacés par
    « Pas assez de répondants pour afficher un taux » : fiche et onglet « Sessions » des
    formations, page « Statistiques par question » et son export CSV, rapport PDF de session,
    cartes « Taux de réussite » du tableau de bord (une session sous le seuil n'apparaît pas dans le
    graphique par session). Une question posée à moins de personnes que le seuil est masquée aussi.
  - **Droit distinct « Lire les résultats nominatifs »** (Administration > Profils, onglet GRC
    Manager). Sans lui, la note et le résultat de chaque participant ne s'affichent ni sur la fiche
    de la formation, ni dans l'onglet « Copies de quiz », ni dans le PDF de session (la feuille
    d'émargement reste), et la session de rattrapage n'est pas proposée ; enregistrer la fiche ne
    modifie pas les résultats déjà saisis. Chacun voit toujours ses propres résultats dans « Mes
    formations » et « Mon espace GRC ». À la mise à jour, les profils qui lisent les formations
    reçoivent ce droit : personne ne perd de fonction.
