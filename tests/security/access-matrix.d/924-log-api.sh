# shellcheck shell=bash
# Issue #924 : couverture de la journalisation, hotes lus par API de l'entite A seulement ; lecture
# par API et reglages des connecteurs refuses en lecture seule ; carte du tableau de bord videe sans droit.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
log_card() {
  body "$BASE/ajax/dashboard.php?action=get_card&dashboard=grcmanager-isms-overview&card_id=grcmanager_log_critical_without_logs&args%5Bwidgettype%5D=bigNumber&args%5Bgridstack_id%5D=matrice&args%5Bforce%5D=1"
}
case $ROLE in
  reader)
    page=$(body "$P/logcoverage.php")
    contains "journalisation : hote lu par API de A" "Hote journaux API securite A" oui "$page"
    contains "journalisation : hote lu par API de B absent" "Hote journaux API securite B" non "$page"
    contains "carte actifs critiques sans journalisation : lien vers la page" "logcoverage.php" oui "$(log_card)"
    expect "front/logcoverage.php : lire une plateforme en lecture seule" 403 \
      "$(code -d "fetch_log_api=1&platform=graylog&_glpi_csrf_token=$(csrf)" "$P/logcoverage.php")"
    expect "front/config.php : regler Graylog en lecture seule" 403 \
      "$(code -d "save_logapi=1&logapi_platform=graylog&logapi_graylog_url_host=graylog.example.test&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    expect "front/config.php : tester Splunk en lecture seule" 403 \
      "$(code -d "test_logapi=1&logapi_platform=splunk&_glpi_csrf_token=$(csrf)" "$P/config.php")"
    ;;
  none)
    contains "carte actifs critiques sans journalisation : videe sans droit" "logcoverage.php" non "$(log_card)"
    ;;
esac
