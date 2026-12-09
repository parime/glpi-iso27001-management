### Fixed

- **Accessibilité, points communs à toutes les pages** (issue #1076, suite de #663, niveau AA du
  RGAA 4.1 et des WCAG 2.2).
  - Chaque page du plugin a un titre `h1` unique, au nom de la page, posé par l'en-tête commun
    (`Menu::header()`, ou `Menu::pageTitle()` pour la configuration et le changement de taille de
    la matrice) : masqué à l'écran, où le fil d'Ariane montre déjà ce nom, il est lu par les
    lecteurs d'écran. Les fiches gardent le `h1` de GLPI : le script commun retire le titre masqué
    quand l'en-tête de fiche de GLPI en apporte un, et en pose un à une page restée sans titre.
  - Thème sombre de GLPI (palettes darker, auror_dark, midnight) : textes secondaires, en-têtes de
    tableau, libellés de groupe des onglets de rubrique, boutons « secondaires », « contour » et
    « fantômes » éclaircis jusqu'à 4,5:1 au moins, dans la teinte de la palette ; avec la palette
    darker, liens éclaircis et texte des boutons principaux en blanc ; bouton « info » assombri.
    Écrans du plugin seulement.
  - Messages annoncés aux lecteurs d'écran : deux zones `role="status"` et `role="alert"` présentes
    dès le chargement de chaque page reçoivent les messages qu'un script fait apparaître (message
    caché puis révélé, comme « Copié » dans la communication de crise ou le résultat du
    préremplissage de la revue des accès) et, après la saisie dans un filtre (référentiels, registres
    ACN, DL 125, RECYF, MITRE ATLAS, exigences d'un référentiel personnalisé), le nombre de lignes
    encore affichées.
  - Contrôle de non-régression : le parcours des pages échoue sur toute page sans `h1` ou avec
    plusieurs ; le test axe-core vérifie aussi, en thème sombre, le contraste des textes
    secondaires, en-têtes de tableau, boutons, liens et onglets des rubriques.
