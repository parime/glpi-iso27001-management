### Fixed

- **Accessibilité de la rubrique « Réglementaire et vie privée »** (issue #1072, suite de #663, niveau
  AA du RGAA 4.1 et des WCAG 2.2) : registre des traitements, demandes d'exercice des droits,
  violations de données, transferts hors EEE, sous-traitants ultérieurs, contacts officiels,
  obligations et calendrier de conformité, expositions à des fuites, et leurs fiches.
  - Ordre des titres : sous le titre de la page, les cartes et les sections des fiches commencent au
    niveau 2 (fiches traitement, violation de données, demande d'exercice des droits, évaluation de
    transfert, sous-traitant ultérieur ; points à traiter des transferts ; mois du calendrier),
    apparence inchangée.
  - Contrastes en thème clair : boutons « contour » jaunes, orange ou rouges de la palette par défaut
    de GLPI assombris dans la même teinte (« Imprimer le registre », « Créer un ticket de suivi »,
    « Mettre à la corbeille »...) ; champs en lecture seule des expositions à des fuites écrits dans
    la couleur du texte.
  - Contrastes en thème sombre : aides des champs, cases à cocher et boutons des fiches éclaircis
    comme le reste du plugin ; points à compléter d'une violation de données et « À vérifier » des
    contacts officiels lisibles ; filtre actif du calendrier de conformité plus contrasté.
  - Calendrier de conformité : le filtre actif (« Toutes les échéances » ou « Mes échéances ») est
    annoncé aux lecteurs d'écran, et le bouton « Copier » du lien d'abonnement a un nom.
  - Focus clavier net sur les boutons, liens et champs de la rubrique, en clair comme en sombre.
  - Contrôle en CI : dix-sept pages de la rubrique ajoutées au test axe-core, contraste vérifié sur
    tout leur contenu, en clair et en sombre, et ordre des titres contrôlé hors formulaires génériques
    (en-tête et sections fixés par GLPI 11).
