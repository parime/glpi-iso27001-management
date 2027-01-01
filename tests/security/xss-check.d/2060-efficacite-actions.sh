# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #2060 : action et verifications d'efficacite piegees, onglet, page de modification, Mon espace.
check "non-conformite (onglet Actions)" \
  "$BASE/ajax/common.tabs.php?_target=/plugins/grcmanager/front/nonconformity.form.php&_itemtype=GlpiPlugin%5CGrcmanager%5CNonconformity&_glpi_tab=GlpiPlugin%5CGrcmanager%5CNonconformityActionTab%241&id=$(xid nonconformity)"
check "front/nonconformityaction.form.php" "$P/nonconformityaction.form.php?id=$(xid nc_action)"
check "Mon espace GRC (actions et verifications)" "$P/myspace.php"
