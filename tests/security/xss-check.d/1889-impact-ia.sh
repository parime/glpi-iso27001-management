# shellcheck shell=bash
# Fragment charge par xss-check.sh (memes fonctions et variables).
# Issue #1889 : evaluation d'impact, notification et AIPD piegees dans les onglets de la fiche du systeme d'IA.
check "onglet Droits fondamentaux d'un systeme d'IA" \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CAiSystem' 'GlpiPlugin%5CGrcmanager%5CAiSystemImpact$1' "$(xid aisystem_1889)")"
