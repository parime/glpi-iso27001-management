# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #885 : motif et commentaire de decision pieges, repris par l'onglet Validation de la cotation.
check "onglet Validation de la cotation du risque" "$(tab GlpiPlugin%5CGrcmanager%5CRisk 'GlpiPlugin%5CGrcmanager%5CRiskRatingRequest$1' "$(id rating_risk_A)")"
