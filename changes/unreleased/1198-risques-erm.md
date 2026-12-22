### Added

- **Risques d'entreprise du plugin ERM dans le rapport au comité des risques** (issue #1198). Quand
  le plugin ERM (daniellopez6/glpi-plugin-erm) est actif, le rapport du trimestre en cours (page et
  PDF) montre une carte « Risques d'entreprise (plugin ERM) » : risques ouverts par niveau résiduel,
  identifiés pendant le trimestre, acceptés, acceptations échues, revues en retard, et les cinq
  risques ouverts au score résiduel le plus élevé (lien vers leur fiche ERM). Lecture seule, par la
  classe du plugin ERM et ses droits dans la session (droit de lecture, puis visibilité de chaque
  risque, y compris le droit « ses propres risques ») ; GRC n'écrit rien chez le plugin ERM et
  n'ouvre aucune entrée par laquelle il écrirait dans GRC. Plugin absent ou inactif, ou droit
  manquant : la carte n'apparaît pas. Pas d'instantané pour les trimestres passés (la tâche
  planifiée n'a pas de session).
