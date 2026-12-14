### Changed

- **Qualité du code : tests des registres sensibles** (issue #1513). Nouveaux tests d'intégration des
  dossiers d'homologation (contenu limité à ce que la personne peut lire, liens refusés vers un objet
  d'une autre entité, purge, état calculé de l'échéance, réglages bornés) et de la conformité
  sécurité du personnel (fiche visible de la personne, du gestionnaire habilité ou du responsable
  hiérarchique seulement, liste et exports limités au périmètre, alerte du responsable au plus une
  fois par semaine), du registre des systèmes d'IA (fermé sans référentiel IA activé, écarts
  calculés, liens limités au périmètre) et du coffre-fort des comptes à privilèges (page, onglet de
  la revue des accès, preuve et effacement d'un import réservés au bon droit). Aucun changement de comportement du plugin.
