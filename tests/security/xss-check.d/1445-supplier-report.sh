# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1445 : signalements de fournisseur pieges (titre, description, contact, motif du rejet).
check "front/supplierreport.php?status=all" "$P/supplierreport.php?status=all"
check "front/supplierreport.php (fournisseur)" "$P/supplierreport.php?status=all&suppliers_id=$(id supplier_tab)"
check "fiche Fournisseur, onglet Signalements" \
  "$BASE/ajax/common.tabs.php?_target=/plugins/grcmanager/front/x.php&_itemtype=Supplier&_glpi_tab=GlpiPlugin%5CGrcmanager%5CSupplierReport\$1&id=$(id supplier_tab)"
