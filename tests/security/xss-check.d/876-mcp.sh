# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #876 : nom de jeton MCP piege dans le bloc Assistant IA (MCP) de l'onglet Connecteurs.
check "front/config.php?tab=connectors (jetons MCP)" "$P/config.php?tab=connectors"
