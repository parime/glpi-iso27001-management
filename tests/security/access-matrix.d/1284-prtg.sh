# shellcheck shell=bash
# Issue #1284 : supervision (NMS), choix de PRTG et de sa cle d'API en lecture seule ; l'adresse
# part en champs separes (hote, port), jamais en adresse complete (issue #1288).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
if [ "$ROLE" = reader ]; then
  expect "configuration : NMS PRTG en lecture seule" 403 \
    "$(code -d "save_zabbix=1&zabbix_nms_type=prtg&prtg_url_host=prtg.example.test&prtg_api_key=mockprtgviewerkey&_glpi_csrf_token=$(csrf)" "$P/config.php")"
fi
