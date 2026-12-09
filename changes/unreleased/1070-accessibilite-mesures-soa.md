### Fixed

- **Accessibilité de la rubrique « Mesures et SoA »** (issue #1070, suite de #663, niveau AA du RGAA 4.1
  et des WCAG 2.2) : référentiels, cadrage, approbation et import CSV de la SoA, couverture par les
  politiques, mesures bloquées, évaluation par référentiel, registres ReCyF, ACN, DL 125 et DORA,
  référentiels personnalisés, fiches des mesures et des exigences.
  - Les titres des cartes passent en `h2`, juste sous le titre `h1` de la page, et leurs sous-titres
    en `h3` : la hiérarchie des titres est continue, sans changement d'apparence.
  - Thème clair : les boutons « contour » primaires restaient écrits dans la couleur primaire de la
    palette, illisible quand elle est pâle (jaune de la palette par défaut, 1,5:1) ; même teinte
    assombrie (au moins 4,5:1). Le bouton « Supprimer le référentiel » (contour rouge) et le bouton
    « Activer » (vert plein) passent aussi au-dessus de 4,5:1, ce dernier dans tous les thèmes.
  - Thème sombre : libellés obligatoires et messages d'erreur en rouge éclairci (registre DORA).
  - Codes de mesures cliquables des tableaux de correspondance : cibles d'au moins 24 px.
  - Champs « Filtrer… » des référentiels nommés pour les lecteurs d'écran (« Filtrer : <référentiel> »).
  - Le contrôle d'accessibilité de la CI (`tests/security/a11y-check.py`) couvre les pages de la
    rubrique, le contraste de tout leur contenu et la taille des cibles.
