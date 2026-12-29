# shellcheck shell=bash
# Fragment charge par xss-check.sh (memes fonctions et variables).
# Issue #1891 : systeme, groupe, formation et personne pieges dans l'onglet « Formation des utilisateurs ».
check "onglet Formation des utilisateurs d'un systeme d'IA" \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CAiSystem' 'GlpiPlugin%5CGrcmanager%5CAiSystemLiteracy$1' "$(xid aisystem_1891)")"
