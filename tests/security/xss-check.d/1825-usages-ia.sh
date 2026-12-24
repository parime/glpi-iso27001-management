# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1825 : nom, editeur et termes pieges d'un outil d'IA du catalogue, nom piege de l'ordinateur.
check "front/aitoolusage.php (usages d'IA reperes)" "$P/aitoolusage.php"
check "front/config.php?tab=assets (catalogue des outils d'IA)" "$P/config.php?tab=assets"
