### Added

- **Assistant IA (MCP) : audits, fournisseurs et continuité** (issue #1433). Le serveur MCP en
  lecture seule répond aussi sur le programme d'audit pluriannuel, les audits planifiés et réalisés,
  les constats et non-conformités avec leurs actions correctives et leur échéance, les fournisseurs
  suivis (criticité, dernière évaluation, prochaine revue, posture externe), les analyses d'impact
  (DMIA, RTO, RPO, tests de reprise et leur résultat) et les plans de continuité et de reprise (statut,
  revue, tests et exercices, manques). Chaque nouvel outil déclare son schéma de sortie. Les mêmes
  données sont proposées en **ressources MCP** (`grcmanager://audits/programme`,
  `grcmanager://audits/{id}`, `grcmanager://suppliers/{id}`, etc.) pour les assistants qui les lisent.
  Mêmes règles que le premier lot : droits GLPI et entités de l'utilisateur du jeton, listes paginées,
  aucune écriture, lecture de chaque ressource inscrite dans **Administration > Journaux**. Trois
  nouvelles cases dans **Configuration > Plugins > GRC Manager**, onglet **Connecteurs**, bloc
  **Assistant IA (MCP)** ; un réglage déjà enregistré ne les coche pas d'office.
