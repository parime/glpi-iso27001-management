### Added

- **Conformité des postes lue dans Microsoft Intune et Microsoft Defender for Endpoint** (issue #839,
  mesures A.8.1, A.8.7, A.8.8 et A.8.24), en lecture seule. Nouvel onglet **Parc > Sécurité du
  parc > Conformité des postes** (groupe Durcissement) : état de conformité Intune (`complianceState`),
  chiffrement (`isEncrypted`), dernière synchronisation, et pour Defender for Endpoint l'état du
  capteur, le niveau d'exposition et les vulnérabilités par machine (gravité, CVE). Chaque appareil
  est rapproché d'un ordinateur GLPI par son numéro de série, puis par son nom ; une machine Defender
  aussi par l'appareil Entra ID d'Intune. Les ordinateurs GLPI inconnus d'Intune ou de Defender sont
  listés comme non gérés. Source de la vue sécurité 360° des ordinateurs, trois indicateurs de risque,
  une carte du tableau de bord et une preuve sur les mesures A.8.1, A.8.7, A.8.8 et A.8.24. Même
  application Entra ID que la couverture MFA : deux cases à cocher dans le bloc Microsoft Entra ID
  de l'onglet Connecteurs, prérequis (permissions `DeviceManagementManagedDevices.Read.All`,
  `Machine.Read.All`, `Vulnerability.Read.All`, licences) vérifiés par « Tester la connexion ». Tâche
  automatique quotidienne désactivée par défaut. Rien n'est jamais lancé ni modifié dans Intune ou
  Defender.
