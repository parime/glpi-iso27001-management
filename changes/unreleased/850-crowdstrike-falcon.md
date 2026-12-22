### Added

- **Connecteur CrowdStrike Falcon en lecture seule** (issue #850, mesures A.8.7, A.8.16, A.5.25 et
  A.5.26), sur le modèle de SentinelOne, Sophos Central et ESET PROTECT. Dans l'onglet
  **Connecteurs** de la configuration : cloud de la console (US-1, US-2, EU-1, US-GOV-1),
  identifiant et secret d'un client d'API qui n'a que la lecture de Hosts et d'Alerts (secret
  chiffré avec la clé de GLPI, jamais réaffiché), test de la connexion avec l'état de chaque
  droit, lecture automatique toutes les heures (désactivée par défaut). Les postes sont rapprochés
  des ordinateurs GLPI (numéro de série, puis nom exact) avec la version du capteur ; les alertes
  sont **proposées** dans Assistance > Incidents de sécurité > Import des alertes EDR, avec la
  tactique et la technique MITRE ATT&CK, et ne deviennent des incidents que sur clic. Cadre
  **Couverture CrowdStrike Falcon** sur les mesures A.8.7 et A.8.16, source dans l'onglet
  Sécurité 360° de l'ordinateur. Rien n'est jamais envoyé à CrowdStrike : ni isolement, ni
  changement d'état d'une alerte.
