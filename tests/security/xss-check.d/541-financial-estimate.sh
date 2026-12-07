# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #541 : description piegee d'une action chiffree, reprise par l'onglet Estimation financiere.
check "onglet Estimation financiere du risque" "$(tab GlpiPlugin%5CGrcmanager%5CRisk 'GlpiPlugin%5CGrcmanager%5CRiskFinancialEstimate$1' "$(id risk)")"
