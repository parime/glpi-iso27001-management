# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #832, lot 2 : matrice regroupee par lieu GLPI (noms de flux et d'extremites pieges).
check "front/networkflow.matrix.php regroupee par site (flux piege)" "$P/networkflow.matrix.php?group=site"
