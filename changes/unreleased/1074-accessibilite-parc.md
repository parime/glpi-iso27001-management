### Fixed

- **Accessibilité de la rubrique « Parc et sécurité technique »** (issue #1074, suite de #663, niveau
  AA du RGAA 4.1 et des WCAG 2.2) : page d'accueil de Parc > Sécurité du parc et ses écrans
  (vulnérabilités du parc, logiciels à surveiller, fin de vie, correctifs, licences, contrôles
  techniques, conformité de configuration et des postes, cloud, chiffrement, journalisation,
  supervision, sauvegardes, messagerie, surface d'attaque, flux réseau, sécurité physique,
  développement et code), import EDR, fiches et onglets de fiche (Sécurité 360°...).
  - Ordre des titres : sous le titre de la page, les cartes commencent au niveau 2 et les sections
    des fiches (flux réseau, évaluation de sécurité physique) aussi, apparence inchangée.
  - En-têtes de tableau : colonnes d'actions et colonnes d'icônes (chiffrement des disques) nommées
    pour les lecteurs d'écran ; colonne d'état de l'aperçu d'import des flux titrée.
  - Contrastes en thème clair : boutons « contour » jaunes, orange, rouges et verts de la palette
    par défaut de GLPI assombris dans la même teinte, bouton « Surveiller » et chiffres clés verts,
    orange ou rouges lisibles ; badge GitHub de la sécurité du code plus contrasté.
  - Contrastes en thème sombre : messages rouges (« En panne depuis... », serveur injoignable),
    aides des champs, boutons des fiches et case « Sous-entités » éclaircis.
  - Focus clavier net sur les boutons, liens et champs de la rubrique, en clair comme en sombre ;
    liens survolés lisibles (la couleur de survol de GLPI est trop pâle).
  - Plus de lien vide pour un modèle de matériel sans nom (fin de vie constructeur).
  - Contrôle en CI : vingt-six pages de la rubrique ajoutées au test axe-core, contraste vérifié
    sur tout leur contenu, en clair et en sombre, et ordre des titres contrôlé.
