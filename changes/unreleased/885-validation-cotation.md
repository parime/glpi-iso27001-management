### Added

- **Validation en plusieurs étapes des modifications de cotation des risques** (issue #885,
  exigences 6.1.2 et 8.2). Facultative, désactivée par défaut : Configuration > Plugins > GRC
  Manager, onglet **Risques**, cadre **Validation des modifications de cotation** (nombre d'étapes,
  de 1 à 5, et groupe valideur de chaque étape). Active, une modification de la probabilité ou de
  l'impact d'un risque existant, initial ou résiduel, n'est plus appliquée directement, qu'elle
  vienne de la fiche du risque, d'une modification en masse, de l'import CSV du registre ou de
  l'API : elle devient une demande, validée étape par étape par un membre du groupe de chaque étape
  (jamais son auteur, jamais deux étapes par la même personne) ou refusée avec un motif ; la
  cotation est appliquée à la dernière validation. Nouvel onglet **Validation de la cotation** sur
  la fiche du risque (demande en cours, avant/après, niveaux, étapes, historique complet), file des
  valideurs dans **GRC > Mon espace**, notifications GLPI (« Modification de cotation à valider »,
  « Modification de cotation tranchée ») et journal d'audit du plugin.
