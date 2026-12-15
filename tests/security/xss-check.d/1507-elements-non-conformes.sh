# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1507 (lot 5) : element de sortie non conforme piege (produit ou service, quantite, description,
# justification). La norme ISO 9001 est activee le temps des controles (super-admin), puis les normes du
# jeu (SMSI et RGPD) sont remises. xss_standards_1507 vient du fragment 1507-etalonnage.sh.
if ! declare -F xss_standards_1507 >/dev/null; then
  xss_standards_1507() {
    local token data s
    token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/front/central.php" | grep -o 'glpi:csrf_token" content="[^"]*"' \
      | sed 's/.*content="//;s/"//')
    data="update_active_standards=1&_glpi_csrf_token=$token"
    for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
    curl -s -o /dev/null -c "$JAR" -b "$JAR" -H 'Sec-Fetch-Site: same-origin' -d "$data" "$P/config.php"
  }
fi
xss_standards_1507 iso27001 iso9001 gdpr
check "front/nonconformingoutput.php" "$BASE/plugins/grcmanager/front/nonconformingoutput.php"
check "fiche d'un element de sortie non conforme" \
  "$BASE/plugins/grcmanager/front/nonconformingoutput.form.php?id=$(id nc_output_A)"
xss_standards_1507 iso27001 gdpr
