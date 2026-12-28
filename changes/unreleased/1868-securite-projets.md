### Added

- **Sécurité dans les projets GLPI** (issue #1868, mesure A.5.8). Nouvel onglet « Sécurité » sur la
  fiche Projet, sans entrée de menu. Sept questions courtes (classification des informations, données
  personnelles, nouveau fournisseur, nouveau service en ligne, exposition à Internet, continuité,
  locaux) donnent le niveau de sécurité du projet : aucun, léger ou complet. Sur demande, les exigences
  de ce niveau deviennent des tâches du projet, sans doublon si l'action est relancée. Les jalons
  (cadrage, conception, avant mise en service) sont visés dans l'ordre par un membre du groupe RSSI, ou
  par le suppléant d'un membre absent (nouveau type de décision délégable « Visa de sécurité des
  projets ») : auteur, date et motif sont gardés, un visa rouvert reste dans la liste des décisions.
  Un jalon dont une exigence n'est pas terminée ne peut être visé qu'avec des réserves motivées.
  Depuis l'onglet : créer un risque du registre relié au projet (plan de traitement), ouvrir l'AIPD,
  relier l'application approuvée et le fournisseur et voir leur état. Les types de projet soumis, les
  questions et les exigences se règlent dans Configuration > Plugins > GRC Manager, onglet Mesures, audits et preuves.
  Preuve automatique sur la mesure A.5.8 (part des projets ouverts depuis douze mois qualifiés, projets
  terminés sans visa), deux cartes de tableau de bord, une source d'indicateur de risque et les jalons
  à viser dans Mon espace GRC. La purge d'un projet efface sa qualification et ses visas.
