### Changed

- **Qualité : tests des imports, des exports et des calculs de risques** (issue #1513). Nouveaux
  tests d'intégration sur l'import des référentiels personnalisés et des profils OSCAL depuis la
  configuration (droits exigés, analyse expirée ou falsifiée refusée, import tracé dans le journal
  d'audit), le dossier surveillé des rapports de configuration (chemin hors du dossier des fichiers
  de GLPI refusé), les actions sur les constats des scanners (fichier avec DTD refusé, rattachement
  à un ordinateur visible seulement, un ticket par constat), la trajectoire projetée des risques et
  les règles du registre (pas de clôture sans plan de traitement, pas de déplacement hors des
  entités de la session). Aucun changement de comportement du plugin.
