# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1918 : revue des alertes Trend Vision One (titre, poste, compte pieges) et postes Trend sans
# ordinateur GLPI, sur la page d'import des alertes EDR ; bloc de reglage du connecteur.
check "front/securityincidentedrimport.php (alertes Trend Vision One)" "$P/securityincidentedrimport.php"
check "front/config.php?tab=connectors (connecteur Trend Vision One)" "$P/config.php?tab=connectors"
