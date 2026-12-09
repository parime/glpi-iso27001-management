### Fixed

- **Accessibilité de la rubrique « Pilotage »** (issue #1066, suite de #663, niveau AA du RGAA 4.1
  et des WCAG 2.2) : tableau de bord du SMSI et ses vues (dont la consolidation par périmètre), score
  de maturité, campagnes de maturité par mesure et leurs onglets, contrôles de cohérence, préparation
  à la certification, ainsi que le journal d'audit des incidents de sécurité.
  - Ordre des titres : cartes de `h3` à `h2` sous le titre de la page (apparence inchangée).
  - Graphiques : alternative textuelle des graphiques du score de maturité (taux par thème, tendance
    mensuelle), des écarts d'une campagne (niveaux actuel et cible par thème) et de la tendance des
    contrôles de cohérence ; jauge décorative masquée, le score restant écrit en clair.
  - Chiffres nommés pour les lecteurs d'écran : nombre d'écarts et évolution depuis le mois
    précédent de chaque règle de cohérence, compteurs des étapes de chaque phase de la préparation.
  - Thème clair : boutons « contour » (« Créer l'action », liens des étapes de la préparation,
    « Vérifier l'intégrité ») assombris dans leur teinte ; badge du niveau de maturité et nombre
    d'écarts d'une règle sur des teintes plus foncées ; textes verts, rouges et orange plus contrastés.
  - Thème sombre : textes de couleur (pénalités du score, évolutions), aides et bouton « Ajouter » du
    formulaire d'une campagne, case « Sous-entités » éclaircis ou contrastés.
  - Tableau de bord : texte des cartes « liste » du plugin (notifications réglementaires à suivre)
    foncé sur leur fond clair.
  - Focus clavier net sur les boutons, liens, champs et sections dépliables ; couleur de survol des
    liens lisible.
