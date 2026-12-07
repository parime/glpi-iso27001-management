# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #917 : reglages Okta et Google Workspace pieges (onglet Connecteurs, page Couverture MFA).
check "front/config.php?tab=connectors (Okta, Google Workspace)" "$P/config.php?tab=connectors"
check "front/mfacoverage.php (lecture directe)"                  "$P/mfacoverage.php"
