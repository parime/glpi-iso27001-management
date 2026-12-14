### Changed

- **Qualité du code : tests des entrées publiques à jeton et du serveur MCP** (issue #1513).
  Nouveaux tests d'intégration du serveur MCP (échecs limités par adresse, même avec un jeton
  valide ; débit limité par jeton ; refus tracés ; outils en lecture seule ; réglages réservés au
  droit de configuration de GLPI ; jeton montré une seule fois), du canal de signalement anonyme,
  de la page de confiance et du signalement par les fournisseurs. Aucun changement de comportement
  du plugin.
