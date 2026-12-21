# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1448 : table de correspondance piegee (nom, source, licence, commentaire, codes) dans la
# liste, le detail d'une table et la recherche des correspondances d'une exigence.
check "front/config.php?tab=frameworks&fm_view" "$P/config.php?tab=frameworks&fm_view=$(xid framework_mapping)"
check "front/config.php?tab=frameworks&fm_code" "$P/config.php?tab=frameworks&fm_framework=nis2&fm_code=21.2.a"
