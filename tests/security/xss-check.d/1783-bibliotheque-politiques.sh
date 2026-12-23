# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1783 : titre, code et texte pieges de la politique diffusee a glpi, dans la bibliotheque.
check "front/policylibrary.php (Mes politiques)" "$P/policylibrary.php"
check "front/policylibrary.php (recherche)" "$P/policylibrary.php?q=xss"
check "front/policylibrary.php (fiche d'une politique)" "$P/policylibrary.php?id=$(xid policy)"
check "onglet Mes politiques" "$(tab Preference 'GlpiPlugin%5CGrcmanager%5CPolicyLibrary$1' 2)"
check "front/policylibrary.php (recherche piegee renvoyee)" "$P/policylibrary.php?q=$(jq -rn --arg c "$CANARY" '$c|@uri')"
