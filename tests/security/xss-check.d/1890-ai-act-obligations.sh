# shellcheck shell=bash
# Fragment charge par xss-check.sh (memes fonctions et variables).
# Issue #1890 : systeme, base de l'UE, justification, document et responsable pieges dans l'onglet
# « Obligations AI Act ».
check "onglet Obligations AI Act d'un systeme d'IA" \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CAiSystem' 'GlpiPlugin%5CGrcmanager%5CAiSystemObligation$1' "$(xid aisystem_1890)")"
