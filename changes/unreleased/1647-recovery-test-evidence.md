### Added

- **Preuve jointe à un test de reprise** (issue #1647, mesure A.5.30, suite de #1637). Dans l'onglet
  **Stratégie de reprise** d'un processus métier, une capture ou un journal de restauration se joint
  au test, à sa saisie ou ensuite (bouton **Joindre**). C'est un document de la GED de GLPI, rangé
  dans l'entité du processus et lisible seulement par qui voit le processus (droit **Continuité
  d'activité** et entité), même avec le droit Documents de GLPI. La preuve apparaît dans l'historique
  des tests de l'actif testé (onglet **Processus métier**), et la preuve des mesures A.8.13 et A.5.30
  compte les tests récents qui en ont une. Elle se retire seule, et disparaît avec le test. Aucun
  autre plugin n'écrit ici : un outil tiers peut produire le fichier, l'utilisateur le joint lui-même.
