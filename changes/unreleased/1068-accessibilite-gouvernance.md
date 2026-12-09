### Fixed

- **Accessibilité de la rubrique « Gouvernance »** (issue #1068, suite de #663, niveau AA du RGAA 4.1
  et des WCAG 2.2) : exigences du SMSI, contexte, matrice des responsabilités, compétences et
  fonctions, politiques, modèles et procédures, formations, objectifs, revues de direction,
  dérogations et décisions déléguées, avec leurs fiches et leurs onglets.
  - Titres continus : les cartes des pages et des onglets passent en `h2` juste sous le titre `h1`
    de la page ou de la fiche, leurs sous-titres en `h3` ; les titres de section des formulaires
    passent aussi en `h2`. Apparence inchangée.
  - Thème clair : avec la palette par défaut de GLPI (primaire jaune pâle), les boutons « contour »
    (téléchargement PDF, ajout d'une procédure, préparation d'une session...) écrivaient leur texte
    à 1,5:1 ; texte dans la même teinte assombrie, au moins 4,5:1. Bouton orange « Répondre » du
    contexte en texte foncé.
  - Thème sombre : aides des formulaires, en-têtes de tableau et liens des fiches de la rubrique
    lisibles (les corrections communes de #1076 s'y appliquent désormais) ; alertes rouges et
    orange de la matrice des responsabilités éclaircies ; bouton « Ouvrir un nouveau cycle » de
    formation assombri.
  - Colonnes d'actions avec un en-tête lu par les lecteurs d'écran ; bouton de dépôt d'une copie
    de quiz (icône seule) nommé.
  - Le contrôle d'accessibilité de la CI (`tests/security/a11y-check.py`) couvre sept pages de la
    rubrique et vérifie le contraste de leurs cartes et de leurs boutons.
