# shellcheck shell=bash
# Issue #1254 : supervision (NMS), equipement et alarme OpManager de l'entite A seulement ; choix du
# type de NMS en lecture seule.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/zabbixmonitoring.php
if [ "$ROLE" = reader ]; then
  contains "supervision NMS : alarme OpManager de A" "Alarme OpManager securite A" oui "$(body "$P/zabbixmonitoring.php")"
  contains "supervision NMS : rien d'OpManager de B" "OpManager securite B" non "$(body "$P/zabbixmonitoring.php")"
  expect "configuration : type de NMS en lecture seule" 403 \
    "$(code -d "save_zabbix=1&zabbix_nms_type=opmanager&opmanager_url=https://opmanager.example.test&_glpi_csrf_token=$(csrf)" "$P/config.php")"
fi
