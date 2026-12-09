# shellcheck shell=bash
# Fragment charge par xss-check.sh (memes fonctions et variables).
# Issue #1414 : activite et groupe pieges dans « Mes responsabilites » (Mon espace GRC) et dans le
# suivi de la prise de connaissance de la matrice.
check "front/myspace.php (mes responsabilites)" "$P/myspace.php"
check "front/responsibilityactivity.php (prise de connaissance)" "$P/responsibilityactivity.php"
