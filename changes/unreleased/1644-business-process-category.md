### Added

- **Catégorie de processus métier** (issue #1644, suite de #1637 et #1634). Nouvel intitulé
  « Catégorie de processus », commun aux entités, géré depuis Configuration > Plugins > GRC Manager,
  onglet Risques et incidents (ajout, nombre de processus par catégorie ; renommer ou supprimer sur
  la fiche de la catégorie). Champ facultatif sur le processus métier, colonne de la liste et de la
  recherche. Le plan de continuité (PDF) range les processus par catégorie, l'export CSV a une
  colonne de la catégorie, et la couverture des sauvegardes donne une synthèse par catégorie des
  processus qui utilisent les actifs. Même droit que les processus (continuité d'activité). Les
  processus existants restent sans catégorie.

### Changed

- **Surface d'intégration** (`docs/INTEGRATION.md`, issue #1644) : nouvelle classe lisible
  `BusinessProcessCategory` (champs `id`, `name`, `comment`, droit de la continuité) et nouveau
  champ stable `plugin_grcmanager_businessprocesscategories_id` de `BusinessProcess` (`0` : sans
  catégorie). La page ne dit plus qu'aucune catégorie de processus n'existe.
