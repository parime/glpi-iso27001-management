### Changed

- **SBOM et VEX des fournisseurs, suite** (issue #1679, après #1443).
  - Réimporter un SBOM n'écrase plus une déclaration VEX importée à part ou saisie dans l'onglet :
    un document VEX explicite l'emporte sur l'analyse intégrée à la nomenclature. Entre deux
    documents de même nature, le plus récent selon la date écrite dans le document l'emporte, et
    non le dernier importé (CycloneDX `metadata.timestamp`, SPDX `creationInfo.created`, OpenVEX
    `last_updated` ou `timestamp`, CSAF `current_release_date`). Les déclarations existantes
    reçoivent leur origine à la mise à jour.
  - L'onglet **SBOM et VEX** de la fiche fournisseur a son encadré « À quoi sert cette page ? ».
  - Les règles de licence (#1446) s'appliquent aux nomenclatures des fournisseurs : badges et
    constats par composant, dérogation rattachable à un composant, et prise en compte dans
    l'encadré de la mesure A.5.32.
