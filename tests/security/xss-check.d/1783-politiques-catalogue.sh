# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1783 (lots 2 a 4) : type piege (catalogue et filtre), extrait piege de la recherche plein
# texte, page de lecture et journal de consultation de la politique piegee.
check "front/policylibrary.php (extrait plein texte piege)" "$P/policylibrary.php?search=xsscherche1783"
check "front/policylibrary.php (filtre par type piege)"     "$P/policylibrary.php?type=%3Csvg%2Fonload%3Dalert(%27xss-canary%27)%3E"
check "front/policylibrary.php (page de lecture piegee)"    "$P/policylibrary.php?id=$(xid policy)"
check "onglet Journal de consultation (politique piegee)"   "$(tab 'GlpiPlugin%5CGrcmanager%5CPolicy' 'GlpiPlugin%5CGrcmanager%5CPolicyConsultation$1' "$(xid policy)")"
