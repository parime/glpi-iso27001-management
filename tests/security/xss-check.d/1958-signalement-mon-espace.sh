# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1958 : signalement piege (setup-xss.d/872-reported-risks.php) dans "Mon espace GRC" et dans "Ce
# qui vous attend" de l'accueil de la rubrique des risques.
check "Mon espace GRC : signalement a trier"      "$P/myspace.php"
check "accueil des risques : signalement a trier" "$P/section.php?section=risk"
