# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #933 : resultat Lynis piege (detail, liste filtree gravite haute) et reglages du dossier surveille.
check "front/configcompliance.php?report Lynis" "$P/configcompliance.php?report=$(xid configscan_lynis)"
check "front/configcompliance.php?high=1"       "$P/configcompliance.php?high=1"
check "front/config.php?tab=connectors"         "$P/config.php?tab=connectors"
