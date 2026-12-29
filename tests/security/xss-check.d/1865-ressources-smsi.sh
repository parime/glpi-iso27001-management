# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1865 : enveloppe et action piegees, page des ressources et onglet du risque.
check "front/ismsresources.php" "$P/ismsresources.php"
check "onglet Ressources du risque" "$(tab GlpiPlugin%5CGrcmanager%5CRisk 'GlpiPlugin%5CGrcmanager%5CIsmsResourceTab$1' "$(id risk)")"
check "onglet Ressources de la mesure" "$(tab GlpiPlugin%5CGrcmanager%5CControl 'GlpiPlugin%5CGrcmanager%5CIsmsResourceTab$1' "$(id control)")"
