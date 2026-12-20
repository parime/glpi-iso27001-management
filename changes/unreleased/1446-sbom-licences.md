### Added

- **Licences des composants des SBOM** (issue #1446, mesures A.5.32 et A.8.28). Nouveau cadre
  « Licences des composants des SBOM » dans Configuration > Plugins > GRC Manager, onglet Parc :
  chaque licence SPDX est autorisée, à examiner ou interdite, avec un statut pour les licences sans
  règle (à examiner par défaut) et quatre familles de copyleft proposées (faible, fort, réseau,
  maximal, d'après la liste du Blue Oak Council). Les identifiants sont vérifiés contre la liste
  officielle des licences SPDX (version 3.29.0), embarquée dans le plugin. Dans l'onglet « SBOM et
  VEX » d'une application, chaque composant a un badge coloré (autorisée, à examiner, interdite,
  licence non déclarée, couverte par une dérogation), les composants à traiter sont listés avec la
  licence en cause, et une dérogation (#170) peut couvrir un composant pour une version ou pour
  toutes. Les expressions SPDX sont lues selon l'annexe D de la spécification SPDX 2.3 : avec AND,
  la règle la plus stricte l'emporte ; avec OR, la plus favorable ; une expression illisible est
  toujours à examiner. Encadré sur la mesure A.5.32 et sur la page du registre du développement
  sécurisé. Calcul local, aucun appel extérieur.
