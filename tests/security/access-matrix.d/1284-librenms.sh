# shellcheck shell=bash
# Issue #1284 : supervision (NMS), choix de LibreNMS et de son jeton en lecture seule ; l'adresse
# part en champs separes (hote, port), jamais en adresse complete (issue #1288).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
if [ "$ROLE" = reader ]; then
  expect "configuration : NMS LibreNMS en lecture seule" 403 \
    "$(code -d "save_zabbix=1&zabbix_nms_type=librenms&librenms_url_host=librenms.example.test&librenms_api_token=mocktoken&_glpi_csrf_token=$(csrf)" "$P/config.php")"
  expect "configuration : essai de connexion en lecture seule" 403 \
    "$(code -d "test_zabbix=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
fi
