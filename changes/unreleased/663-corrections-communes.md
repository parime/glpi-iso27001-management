### Fixed

- **Accessibilité, corrections communes** (issue #663, audit complet de décembre).
  - Contraste (WCAG 1.4.3, RGAA 3.2), sur tous les écrans du plugin et ses formulaires génériques :
    - en thème clair : boutons « contour » et « fantôme » (primaire, avertissement, succès, danger) et boutons pleins « succès », « danger » et « info » ;
    - choix des normes actives de la configuration ;
    - adresse du centre de confiance ;
    - en thème sombre, les règles déjà appliquées aux écrans du plugin valent aussi pour ses formulaires génériques : aides, liens, boutons pleins et case « Sous-entités ».
  - Ordre des titres : les cartes des pages de synthèse passent en h2 sous le titre h1 de la page. Sont concernées les pages Systèmes d'IA, Pertes, Coffre des comptes à privilèges, Bibliothèque de réponses, Homologations, Simulation des risques, Rapport du comité des risques, Correspondance des référentiels, Validation de la matrice des responsabilités, Centre de confiance, Préparation NIS2 et Abonnements à l'état des services. Les blocs de la page de configuration ont aussi été remontés : le premier titre de chaque bloc passe en h2, sans changement de taille.
  - Rapport du comité des risques : la première colonne a un en-tête nommé, visible des seuls lecteurs d'écran.
