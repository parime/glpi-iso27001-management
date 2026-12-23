# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #850 : revue des alertes CrowdStrike Falcon (titre, poste, compte piegees) et postes
# CrowdStrike sans ordinateur GLPI, sur la page d'import des alertes EDR ; bloc de reglage du connecteur.
check "front/securityincidentedrimport.php (alertes CrowdStrike Falcon)" "$P/securityincidentedrimport.php"
check "front/config.php?tab=connectors (connecteur CrowdStrike Falcon)" "$P/config.php?tab=connectors"
