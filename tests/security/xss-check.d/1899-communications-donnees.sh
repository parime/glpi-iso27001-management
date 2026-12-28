# shellcheck shell=bash
# Fragment charge par xss-check.sh (memes fonctions et variables).
# Issue #1899 : champs texte pieges d'une communication de donnees.
check "front/datadisclosure.php"            "$P/datadisclosure.php"
check "front/datadisclosure.form.php"       "$P/datadisclosure.form.php?id=$(xid disclosure_xss)"
check "onglet Communications d'un ticket"   "$(tab Ticket 'GlpiPlugin%5CGrcmanager%5CDataDisclosure$1' "$(id disclosure_ticket)")"
