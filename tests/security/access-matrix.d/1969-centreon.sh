# shellcheck shell=bash
# Issue #1969 : supervision (NMS), hote et probleme Centreon de l'entite A seulement ; choix de Centreon
# et de son jeton en lecture seule. L'adresse part en champs separes (issue #1288).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/zabbixmonitoring.php
if [ "$ROLE" = reader ]; then
  contains "supervision NMS : probleme Centreon de A" "Probleme Centreon securite A" oui "$(body "$P/zabbixmonitoring.php")"
  contains "supervision NMS : rien de Centreon de B" "Centreon securite B" non "$(body "$P/zabbixmonitoring.php")"
  expect "configuration : NMS Centreon en lecture seule" 403 \
    "$(code -d "save_zabbix=1&zabbix_nms_type=centreon&centreon_url_host=centreon.example.test&centreon_api_token=mocktoken&_glpi_csrf_token=$(csrf)" "$P/config.php")"
fi
