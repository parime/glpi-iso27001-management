# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1198 : liste des actions de traitement (description et titre du risque pieges, jeu de
# l'issue #1182), rapport au comite avec ses liens, liste de la tolerance depassee.
check "liste des actions de traitement" "$P/risktreatmentaction.php"
check "rapport au comite des risques (chiffres cliquables)" "$P/riskcommitteereport.php"
check "appetence, risques au-dela de la tolerance" "$P/riskappetite.php?position=above_tolerance"
