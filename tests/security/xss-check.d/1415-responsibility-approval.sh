# shellcheck shell=bash
# Fragment charge par xss-check.sh (memes fonctions et variables).
# Issue #1415 : version piegee de la matrice des responsabilites (motif, message, copie figee,
# changements) sur la page d'approbation, et etat de la matrice sur sa page.
check "front/responsibilityapproval.php (approbation de la matrice)" "$P/responsibilityapproval.php"
check "front/responsibilityactivity.php (etat de la version)" "$P/responsibilityactivity.php"
