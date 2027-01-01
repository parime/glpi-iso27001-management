### Added

- **État des connecteurs** (idée reprise du plugin Docker Inventory). Un tableau en tête de Configuration >
  Connecteurs montre la dernière lecture de chaque outil réglé, la raison d'un échec et l'étape suivante. Les pages
  qui dépendent d'un outil annoncent une lecture en échec en haut de la page : une liste ancienne ne passe plus pour à
  jour. Chacun ne voit que les outils des pages et des entités auxquelles il a accès.
- Import CSV de la SoA : les en-têtes `applicability` et `implementation_status` sont acceptés, comme les en-têtes
  français du fichier exporté.

### Changed

- **Une question avant chaque suppression** : une soixantaine de boutons supprimaient, retiraient ou remettaient à zéro
  sans demander confirmation. La question dit ce qui est perdu et ce qui est gardé. Un test refuse un nouveau bouton
  sans question.

### Fixed

- Imports CSV des alertes EDR, de la journalisation, de l'authentification multifacteur, des partages, du coffre-fort et
  des contrôleurs de serveurs : une colonne française avec un accent (« Hôte », « Gravité », « Modèle ») n'était pas
  reconnue. Les noms français sont acceptés avec ou sans accents.
- Coffre-fort : un fichier avec une colonne française de secret (« Clé API », « Code PIN », « Jeton ») est refusé en
  entier, comme avec son nom anglais.
- Quiz d'une formation : le bouton d'envoi de la copie n'apparaît plus deux fois.
