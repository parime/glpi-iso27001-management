# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1880 : justification d'une exigence et controle d'une obligation pieges. La norme ISO 37301 est
# activee le temps des controles (super-admin), puis les normes du jeu (SMSI et RGPD) sont remises.
xss_standards_1880() {
  local token data s
  token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/front/central.php" | grep -o 'glpi:csrf_token" content="[^"]*"' \
    | sed 's/.*content="//;s/"//')
  data="update_active_standards=1&_glpi_csrf_token=$token"
  for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
  curl -s -o /dev/null -c "$JAR" -b "$JAR" -H 'Sec-Fetch-Site: same-origin' -d "$data" "$P/config.php"
}
xss_standards_1880 iso27001 iso37301 gdpr
check "front/iso37301requirement.php" "$P/iso37301requirement.php"
check "evaluation d'une exigence d'ISO 37301" "$P/iso37301requirement.php?code=4.5"
check "controle associe d'une obligation" "$P/complianceobligation.form.php?id=$(id obligation_1880)"
xss_standards_1880 iso27001 gdpr
