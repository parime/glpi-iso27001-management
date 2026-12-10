# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1444 : onglet « Risque residuel propose » du risque piege (titre, mesure liee piegee) et
# resume sur la fiche du risque.
check "onglet Risque residuel propose du risque piege" \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CRisk' 'GlpiPlugin%5CGrcmanager%5CRiskResidualSuggestion$1' "$(id risk)")"
