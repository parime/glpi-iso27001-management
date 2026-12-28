### Added

- **Connecteur Trend Vision One, en lecture seule** (issue #1918). Les alertes Workbench sont proposées
  comme incidents de sécurité dans Assistance > Incidents de sécurité > Import des alertes EDR, sans
  création automatique ; les postes sont rapprochés des ordinateurs de GLPI et leur couverture sert de
  preuve des mesures A.8.7 et A.8.16, de la page Couverture EDR et de l'onglet Sécurité 360°. Réglage
  dans la configuration du plugin, onglet Connecteurs : région, clé d'API (chiffrée, jamais réaffichée)
  et test de la connexion. Désactivé par défaut ; rien n'est envoyé à Trend Vision One. Construit sur la
  documentation publique de Trend et testé avec des données simulées, pas sur une vraie console.
