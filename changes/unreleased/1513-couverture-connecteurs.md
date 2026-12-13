### Changed

- **Qualité du code : tests des connecteurs et des appels sortants** (issue #1513). Nouveaux tests
  d'intégration des blocs de réglages des connecteurs (enregistrement refusé sans le droit de
  modification, adresses et identifiants invalides refusés, secrets chiffrés en base et jamais
  réaffichés), du point de passage unique des appels HTTP sortants (adresses déguisées refusées,
  épinglage sur l'adresse contrôlée, corps envoyé, erreurs de transport), et des ponts en lecture
  seule vers les plugins Wazuh et assetsign (cloisonnement par entité). Aucun changement de
  comportement du plugin.
