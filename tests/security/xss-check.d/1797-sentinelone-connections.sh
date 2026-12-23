# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1797 : nom de site piege d'une connexion SentinelOne.
check "front/config.php?tab=connectors (connexions SentinelOne)" "$P/config.php?tab=connectors"
check "front/parkvulnerability.php (filtre par site SentinelOne)" "$P/parkvulnerability.php"
