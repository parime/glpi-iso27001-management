# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1506 (lot 1) : aspect environnemental piege (aspect, activite, impact, maitrise, actions). La
# norme ISO 14001 est activee le temps des controles (super-admin), puis les normes du jeu (SMSI et
# RGPD) sont remises.
xss_standards_1506() {
  local token data s
  token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/front/central.php" | grep -o 'glpi:csrf_token" content="[^"]*"' \
    | sed 's/.*content="//;s/"//')
  data="update_active_standards=1&_glpi_csrf_token=$token"
  for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
  curl -s -o /dev/null -c "$JAR" -b "$JAR" -H 'Sec-Fetch-Site: same-origin' -d "$data" "$P/config.php"
}
xss_standards_1506 iso27001 iso14001 gdpr
check "front/environmentalaspect.php" "$BASE/plugins/grcmanager/front/environmentalaspect.php"
check "fiche d'un aspect environnemental" \
  "$BASE/plugins/grcmanager/front/environmentalaspect.form.php?id=$(id environmental_aspect_A)"
xss_standards_1506 iso27001 gdpr
