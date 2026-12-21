### Changed

- **Normes actives : pilotage et tableau de bord sans le SMSI** (issue #1567, troisième lot). Quand
  ISO/IEC 27001 n'est pas une norme active (ISO 9001 seule, par exemple), les écrans de pilotage
  parlent du « système de management » : nom du tableau de bord (**GRC Manager - Vue d'ensemble**,
  appliqué à l'enregistrement des normes actives si le nom par défaut n'a pas été changé) et message
  « tableau de bord indisponible », cartes des écarts de cohérence et des objectifs par statut,
  page, bloc de configuration et rapport PDF des contrôles de cohérence, composantes et graphique
  par thème du score de maturité, dossier de revue de direction (PDF), colonnes du rapport du
  contexte, étape des droits de la liste de démarrage. Les rappels des tests d'efficacité et
  l'escalade des tests automatisés (configuration et onglet d'une mesure) parlent du **groupe
  d'accès à tous les audits** au lieu du **groupe RSSI**. Avec ISO/IEC 27001 active, rien ne change.
