### Added

- **Mesures bloquées : filtre par catégorie et export CSV** (issue #2007). La page n'affiche, ne
  compte et n'exporte que la catégorie choisie ; le fichier reprend le filtre et le tri de l'écran.
- **Mesures bloquées : nouvelles sources** (issue #2007). Imports Docker Inventory trop anciens
  (A.5.9), images de conteneurs vulnérables (A.8.8), configuration à risque et exceptions expirées
  (A.8.9), fiches de remise ou de restitution AssetSign expirées sans signature (A.5.9, A.5.10,
  A.5.11), charte informatique non signée par tous (A.5.10, A.6.3), politiques en attente
  d'approbation ou refusées (A.5.1). La Déclaration d'Applicabilité non approuvée est signalée une
  fois pour toute la page, sans compter comme un blocage de chaque mesure.
- **Alerte avant l'échéance d'une licence logicielle** (issue #2007, A.5.32), à activer dans
  **Configuration > Plugins > GRC Manager**, onglet Parc : une notification par entité pour les
  licences utilisées, bientôt expirées et sans renouvellement saisi, une seule fois par date
  d'échéance. Désactivée par défaut.
- **Écarts de compétence : destinataire « Responsable hiérarchique de la personne »** (issue #2007),
  à ajouter dans la notification GLPI. Il reçoit les écarts de ses collaborateurs qu'il peut lire.

### Changed

- **Écarts de compétence** (issue #2007) : un écart comblé puis réapparu est signalé de nouveau, et
  chaque destinataire reçoit les écarts des entités qu'il peut lire. Un responsable qui ne voit
  qu'une partie des entités est donc prévenu pour cette partie.
