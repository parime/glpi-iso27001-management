# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1441 : canal de signalement anonyme (objet, texte et messages pieges), liste et fiche.
check "signalements d'alerte (liste)" "$P/whistleblowreport.php?filter=all"
check "signalement d'alerte (fiche)" "$P/whistleblowreport.form.php?id=$(id whistleblow_A)"
