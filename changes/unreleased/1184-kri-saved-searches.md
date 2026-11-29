### Added

- **KRI alimentés par une recherche enregistrée de GLPI** (issue #1184, clause 9.1). Nouvelle source
  d'indicateur de risque « Recherche enregistrée de GLPI (nombre de résultats) » : le nombre de
  résultats d'une de ses recherches ou d'une recherche publique, compté sur l'entité du KRI et ses
  sous-entités, avec seuils, alertes et historique comme les autres sources. La recherche est
  exécutée par le moteur de recherche de GLPI avec les droits de la personne qui l'a choisie
  (relevé à la demande par elle seule, relevé quotidien par l'action automatique en ligne de
  commande) ; une recherche privée d'un autre utilisateur, un type de plugin ou à visibilité
  personnelle et un type que l'on ne lit pas en entier sont refusés ; le KRI n'est montré (fiche,
  liste, tableau de bord, rapport, alertes) qu'à qui remplit les mêmes conditions.
- **Rapport trimestriel au comité de direction** (issue #1184, clause 9.3). GRC > Analyses de
  risques > Rapport au comité des risques : risques SI et risques fournisseurs ouverts par niveau et
  leur carte, actions de traitement en retard et KRI de l'entité active et de ses sous-entités,
  comparés au trimestre précédent, en page et en PDF. Instantané trimestriel tenu à jour chaque jour
  par l'action automatique « riskcommitteesnapshot ».

### Changed

- **Chiffres des risques cliquables dans le tableau de bord** (issue #1184) : risques ouverts, par
  niveau, par catégorie, à revoir, risques fournisseurs par niveau et KRI par statut ouvrent la liste
  correspondante, avec les droits habituels de la liste.
