# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1881 : justifications piegees d'une exigence d'ISO 37001 et d'une mesure Sapin II. Les deux
# normes sont activees le temps des controles (super-admin), puis celles du jeu (SMSI et RGPD) remises.
xss_standards_1881() {
  local token data s
  token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/front/central.php" | grep -o 'glpi:csrf_token" content="[^"]*"' \
    | sed 's/.*content="//;s/"//')
  data="update_active_standards=1&_glpi_csrf_token=$token"
  for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
  curl -s -o /dev/null -c "$JAR" -b "$JAR" -H 'Sec-Fetch-Site: same-origin' -d "$data" "$P/config.php"
}
xss_standards_1881 iso27001 iso37001 sapin2 gdpr
check "front/iso37001requirement.php" "$P/iso37001requirement.php"
check "evaluation d'une exigence d'ISO 37001" "$P/iso37001requirement.php?code=8.2"
check "front/sapin2measure.php" "$P/sapin2measure.php"
check "evaluation d'une mesure Sapin II" "$P/sapin2measure.php?code=17.3"
xss_standards_1881 iso27001 gdpr
