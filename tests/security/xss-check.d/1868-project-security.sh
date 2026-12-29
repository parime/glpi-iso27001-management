# shellcheck shell=bash
# Fragment charge par xss-check.sh (memes fonctions et variables).
# Issue #1868 : projet, application liee, commentaire et motif pieges dans l'onglet « Securite ».
check "onglet Securite d'un projet" "$(tab Project 'GlpiPlugin%5CGrcmanager%5CProjectSecurity$1' "$(xid project_1868)")"
