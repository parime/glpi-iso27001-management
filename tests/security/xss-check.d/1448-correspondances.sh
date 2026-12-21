# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1448 : table de correspondance piegee (nom, source, licence, commentaire, codes) dans la
# liste de la configuration, la page de consultation, le detail d'une table et la recherche des
# correspondances d'une exigence.
check "front/config.php?tab=frameworks (tables de correspondance)" "$P/config.php?tab=frameworks"
check "front/frameworkmapping.php?view" "$P/frameworkmapping.php?view=$(xid framework_mapping)"
check "front/frameworkmapping.php?code" "$P/frameworkmapping.php?framework=nis2&code=21.2.a"
