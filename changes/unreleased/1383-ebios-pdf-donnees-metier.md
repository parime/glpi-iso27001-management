### Added

- **Rapport PDF EBIOS RM : données métier de chaque valeur métier** (issue #1383, suite de #1372).
  L'atelier 1 du rapport cite, sous chaque valeur métier, les données métier reliées avec leur
  classification (confidentialité, intégrité, disponibilité) et l'indication « contient des données
  personnelles ». Les droits du lecteur sont respectés : une donnée qu'il ne peut pas consulter
  (droit de la continuité ou entité) n'est jamais nommée, seulement comptée.

### Changed

- **Fiche de la donnée métier : 7 onglets au plus** (issue #1383). Les onglets « EBIOS RM » et
  « Registre des activités de traitement » sont regroupés dans un seul onglet **Usages (EBIOS RM,
  traitements)** à deux sections, chacune affichée selon son droit. Les actions relier et délier un
  traitement et le bouton « Marquer comme contenant des données personnelles » restent dans la
  section du registre ; les anciens liens vers l'onglet du registre restent servis.
