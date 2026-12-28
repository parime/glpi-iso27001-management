# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1864 : objet, textes, commentaire d'approbation et tache pieges d'une modification du SMSI.
check "front/ismschange.php (modifications du SMSI)"        "$P/ismschange.php"
check "front/ismschange.form.php (fiche piegee)"            "$P/ismschange.form.php?id=$(xid ismschange_xss)"
check "onglet Analyse d'impact de la modification piegee"  "$(tab 'GlpiPlugin%5CGrcmanager%5CIsmsChange' 'GlpiPlugin%5CGrcmanager%5CIsmsChangeTask$1' "$(xid ismschange_xss)")"
