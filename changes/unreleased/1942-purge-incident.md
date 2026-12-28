### Fixed

- **Purge d'un incident de sécurité : plus de lignes liées oubliées** (issue #1942). Supprimer
  définitivement un incident laissait en base ses CVE, indicateurs de compromission, techniques,
  actions, tâches de playbook, imports EDR et membres d'équipe, avec un avertissement par type dans
  le journal de GLPI. Ces lignes partent maintenant avec l'incident, et chaque suppression est tracée
  dans le journal d'audit des incidents (sauf les imports EDR, qu'il ne suit pas). La mise à jour
  retire aussi celles qui restaient d'incidents déjà supprimés et indique leur nombre ; les
  incidents à la corbeille ne sont pas touchés.
