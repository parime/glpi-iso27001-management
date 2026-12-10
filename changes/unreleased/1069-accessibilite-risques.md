### Fixed

- **Accessibilité de la rubrique « Risques »** (issue #1069, suite de #663, niveau AA du RGAA 4.1 et
  des WCAG 2.2).
  - Cartographie des risques : le niveau de chaque case (faible, moyen, élevé, critique) est écrit en
    toutes lettres sous le nombre de risques, lisible sans la couleur ; chaque case annonce aux
    lecteurs d'écran le nombre de risques, la probabilité, l'impact et le niveau ; en-têtes de
    lignes et de colonnes reliés aux cases.
  - Ordre des titres : sous le titre de la page, les cartes commencent au niveau 2 (import et
    export, signalements à trier, appétence, applications approuvées, effet domino, trajectoire du
    registre, historique d'un indicateur, plan de traitement, sections des fiches risque et
    dérogation), apparence inchangée.
  - Contrastes en thème clair : boutons « contour » jaunes ou orange de la palette par défaut de
    GLPI et boutons pleins « Accepter » et « Relier » de la file des signalements assombris dans la
    même teinte (au moins 4,5:1).
  - Contrastes en thème sombre : aides des champs, cases à cocher et boutons des fiches (risque,
    dérogation, risque fournisseur, indicateur, processus métier, étude EBIOS RM, modèle de
    questionnaire) éclaircis comme le reste du plugin ; textes d'avertissement des applications
    approuvées lisibles.
  - Focus clavier net sur les boutons, liens, champs et cases de la cartographie.
  - Contrôle en CI : neuf pages de la rubrique ajoutées au test axe-core, contraste vérifié sur tout
    leur contenu, en clair et en sombre, et ordre des titres contrôlé.
