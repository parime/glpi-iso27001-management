# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1507 (lot 7) : evaluation qualite piegee (conditions, commentaire) du fournisseur de l'entite A.
# La norme ISO 9001 est activee le temps des controles (super-admin), puis les normes du jeu (SMSI et
# RGPD) sont remises. xss_standards_1507 vient du fragment 1507-etalonnage.sh.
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
check "front/supplierqualityevaluation.php" "$BASE/plugins/grcmanager/front/supplierqualityevaluation.php"
check "fiche Fournisseur, onglet Qualite" \
  "$BASE/ajax/common.tabs.php?_target=/plugins/grcmanager/front/x.php&_itemtype=Supplier&_glpi_tab=GlpiPlugin%5CGrcmanager%5CSupplierQualityEvaluation\$1&id=$(id supplier_quality_A)"
xss_standards_1507 iso27001 gdpr
