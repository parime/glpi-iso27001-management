### Added

- **Disponibilité des hôtes mesurée par la supervision** (issue #945, suite de #836). Avec Zabbix,
  la disponibilité de chaque hôte est lue dans les tendances horaires de ses éléments de ping
  (`icmpping`, sinon `agent.ping`) par `item.get`, `trend.get` et `history.get` (heures où l'hôte a
  été tour à tour joignable et injoignable), toujours en lecture seule. La liste des actifs, les
  hôtes non rapprochés et l'onglet de l'actif disent si le chiffre est mesuré (ping ICMP, ping de
  l'agent) ou estimé d'après les problèmes de gravité haute. Capacité déclarée par chaque pilote
  (`MonitoringDriver::CAPABILITY_HOST_AVAILABILITY`) : un pilote qui ne la fournit pas (OpManager)
  garde l'estimation et la page l'indique. Une mesure refusée ou en échec n'empêche pas la lecture.
- **Carte du tableau de bord « Actifs critiques non supervisés (NMS) »** et constat de la
  préparation à la certification (étape de la déclaration d'applicabilité).

### Changed

- **Rapprochement d'hôtes commun** (`Services/Reconciliation`) à la supervision, à la couverture de
  la journalisation et aux sauvegardes : même inventaire des actifs, même criticité, même ordre de
  rapprochement (numéro de série, nom, nom court, adresse IP), sans changement de comportement.
- L'indicateur de risque « Problèmes ouverts de gravité haute (NMS) » ne compte plus les hôtes non
  rapprochés d'un actif de l'entité des lectures.
