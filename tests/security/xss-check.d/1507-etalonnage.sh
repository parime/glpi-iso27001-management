# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1507 (lot 4) : etalonnage et plan pieges (organisme, certificat, commentaires). La norme
# ISO 9001 est activee le temps des controles (super-admin), puis les normes du jeu (SMSI et RGPD)
# sont remises.
xss_standards_1507() {
  local token data s
  token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/front/central.php" | grep -o 'glpi:csrf_token" content="[^"]*"' \
    | sed 's/.*content="//;s/"//')
  data="update_active_standards=1&_glpi_csrf_token=$token"
  for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
  curl -s -o /dev/null -c "$JAR" -b "$JAR" -H 'Sec-Fetch-Site: same-origin' -d "$data" "$P/config.php"
}
xss_standards_1507 iso27001 iso9001 gdpr
check "front/calibrationplan.php" "$BASE/plugins/grcmanager/front/calibrationplan.php"
check "onglet Etalonnage d'un ordinateur" \
  "$(tab Computer 'GlpiPlugin%5CGrcmanager%5CCalibrationPlan$1' "$(id computer_A)")"
xss_standards_1507 iso27001 gdpr
