### Added

- **Niveau minimal d'activité et ressources de reprise des processus métier** (issue #1896,
  ISO 22301 8.2.2 et 8.3, mesure A.5.30). Nouvel onglet « Ressources de reprise » sur la fiche du
  processus, sans entrée de menu : à chaque palier de temps, part d'activité à rétablir (MBCO),
  effectif et postes minimaux ; puis personnes et équipes clés, sites de repli et leur capacité,
  documents vitaux, et les éléments ou fournisseurs indispensables, choisis parmi les dépendances
  déjà liées. Le mode dégradé et les données métier déjà saisis sont rappelés, pas redemandés. Les
  incohérences sont signalées sans rien corriger : niveau attendu après la durée maximale
  d'interruption ou qui baisse, ressource qui reprend trop tard, personne clé unique de plusieurs
  processus critiques, site de repli trop petit, fournisseur sans évaluation ni plan. Ces besoins
  figurent dans le plan de continuité en PDF, la cellule de crise et la preuve de la mesure A.5.30.
  Les paliers se règlent dans Configuration > Plugins > GRC Manager, onglet Risques et incidents.
  Droits : ceux de la continuité, dans l'entité du processus. Les BIA existantes ne changent pas.
