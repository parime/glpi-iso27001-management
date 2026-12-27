# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1832 : tableau QRQC piege (equipe, unite de travail, indicateur, commentaire) et objectif de la
# semaine piege. La norme ISO 45001 est activee le temps des controles (super-admin), puis les normes du
# jeu (SMSI et RGPD) sont remises. xss_standards_1508 vient du fragment 1508-risques-professionnels.sh
# (redefinie ici s'il manque).
if ! declare -F xss_standards_1508 >/dev/null; then
  xss_standards_1508() {
    local token data s
    token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/front/central.php" | grep -o 'glpi:csrf_token" content="[^"]*"' \
      | sed 's/.*content="//;s/"//')
    data="update_active_standards=1&_glpi_csrf_token=$token"
    for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
    curl -s -o /dev/null -c "$JAR" -b "$JAR" -H 'Sec-Fetch-Site: same-origin' -d "$data" "$P/config.php"
  }
fi
xss_standards_1508 iso27001 iso45001 gdpr
check "front/qrqcboard.php" "$BASE/plugins/grcmanager/front/qrqcboard.php"
check "fiche d'un tableau QRQC" "$BASE/plugins/grcmanager/front/qrqcboard.form.php?id=$(id qrqc_board_A)"
check "tableau QRQC de la semaine" \
  "$BASE/plugins/grcmanager/front/qrqcboard.view.php?id=$(id qrqc_board_A)&week=2020-W01"
check "compte rendu QRQC de la semaine" \
  "$BASE/plugins/grcmanager/front/qrqcboard.report.php?id=$(id qrqc_board_A)&week=2020-W01"
xss_standards_1508 iso27001 gdpr
