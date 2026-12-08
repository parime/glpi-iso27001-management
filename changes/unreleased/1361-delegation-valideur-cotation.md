### Added

- **Validation des cotations pendant l'absence d'un valideur** (issue #1361, suite de #885). Le
  suppléant déclaré dans GLPI (préférences, onglet **Suppléants autorisés**, dates de début et de
  fin) tranche l'étape pour le compte du valideur absent, une fois **Validation de la cotation des
  risques** cochée dans Configuration > Plugins > GRC Manager, onglet **Personnes**, encadré
  **Délégation pendant une absence**. Il est prévenu par la notification « Modification de cotation
  à valider », retrouve la demande dans **GRC > Mon espace** (« Pour le compte de ... ») et décide
  depuis l'onglet **Validation de la cotation** du risque ; l'historique de la demande indique
  « X pour le compte de Y », la décision figure dans **Décisions déléguées** et dans le journal
  d'audit. Jamais l'auteur de la demande, même par délégation, ni deux étapes par la même personne.
