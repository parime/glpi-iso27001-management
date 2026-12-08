### Added

- **Virtualisation : Proxmox VE et vCenter en lecture seule** (issue #840, mesures A.5.9 et A.8.14).
  Parc > Sécurité du parc, groupe Supervision, onglet « Virtualisation » : hôtes, clusters et VM lus
  par l'API REST de Proxmox VE (jeton d'API, rôle PVEAuditor) et de vCenter (compte en lecture seule),
  rapprochés des ordinateurs GLPI (identifiant SMBIOS, nom, adresse) ; VM absentes de GLPI, instantanés
  Proxmox VE plus anciens que l'âge maximal (onglet Parc de la configuration), VM critiques sans haute
  disponibilité et VM critiques ou d'un même processus métier concentrées sur un seul hôte. Onglet
  « Virtualisation » sur la fiche Ordinateur (VM ou hôte), source de la vue sécurité 360°, preuve des
  mesures et trois indicateurs de risque. Connexions dans Configuration > Connecteurs avec « Tester la
  connexion » ; secrets chiffrés ; lecture automatique quotidienne désactivée par défaut. Rien n'est
  jamais lancé ni modifié dans les hyperviseurs ; les instantanés vCenter ne sont pas exposés par son
  API REST.
