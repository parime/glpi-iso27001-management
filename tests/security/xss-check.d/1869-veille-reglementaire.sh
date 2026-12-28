# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1869 : textes, lien et action pieges d'une evolution reglementaire, publication piegee d'un flux.
check "front/regulatorychange.php (registre et publications)" "$P/regulatorychange.php"
check "front/regulatorychange.form.php (fiche piegee)"        "$P/regulatorychange.form.php?id=$(xid regulatorychange_xss)"
check "onglet Actions de l'evolution piegee"                  "$(tab 'GlpiPlugin%5CGrcmanager%5CRegulatoryChange' 'GlpiPlugin%5CGrcmanager%5CRegulatoryChangeTask$1' "$(xid regulatorychange_xss)")"
