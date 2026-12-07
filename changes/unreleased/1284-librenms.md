### Added

- **Supervision (NMS) : pilote LibreNMS** (issue #1284, mesures A.8.16, A.8.6 et A.5.30). Nouveau
  type de NMS « LibreNMS », en lecture seule : version, équipements, règles d'alerte et alertes
  ouvertes, par l'API REST v0 et un jeton d'API envoyé dans l'en-tête `X-Auth-Token`, jamais dans
  l'adresse. Les équipements sont rapprochés des actifs GLPI par leur nom, leur adresse IP ou leur
  numéro de série ; un équipement désactivé ou ignoré n'est pas supervisé ; la gravité vient de la
  règle (critical, warning) ; l'acquittement fait dans LibreNMS est affiché. Pas de SLA ni d'heure
  de retour à la normale. Écrit d'après la documentation officielle avec un faux serveur
  (`tests/mock-librenms/`), pas encore vérifié sur une instance réelle ; le fuseau horaire des
  heures d'alerte est une hypothèse à vérifier (`LibreNmsDriver::TIMESTAMP_ZONE`). Code repris du
  plugin « NMS Integration » (Teguh DHAMAR, GPL-3.0-or-later), voir `NOTICE`.

### Changed

- Supervision (NMS) : le badge d'acquittement d'un problème nomme l'outil lu (« Acquitté dans
  LibreNMS »), et non plus toujours Zabbix.
