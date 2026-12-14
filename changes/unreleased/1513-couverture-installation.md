### Changed

- **Qualité du code : tests de la mise à jour et des déclarations du plugin** (issue #1513).
  L'installation rejouée sur une base déjà installée, comme lors d'une mise à jour, est vérifiée :
  rien n'est dupliqué (droits, notifications, colonnes des listes, tâches planifiées, catalogue des
  mesures et des exigences), rien de ce que l'organisation a saisi n'est écrasé. Un garde-fou liste
  les seules pages ouvertes sans session, chacune protégée par son propre jeton, et vérifie que
  chaque crochet déclaré mène à du code existant. Aucun changement de comportement du plugin.
- **Qualité du code : cycle complet de désinstallation puis d'installation mesuré** (issues #1501 et
  #1513). La CI rejoue, après la suite d'intégration, la désinstallation puis l'installation par les
  fonctions que GLPI appelle (suite PHPUnit « install-cycle », GLPI 11 et 12) : seules les tables à
  valeur probante (journal d'audit chaîné, empreintes des preuves d'incident) restent après la
  désinstallation, aucun droit ni tâche planifiée ne subsiste, et l'installation recrée le même
  schéma. Sa couverture est transmise à SonarQube Cloud.
