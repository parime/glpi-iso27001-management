# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #850 : revue des detections ESET PROTECT (titre, poste, compte piegees) et postes ESET sans
# ordinateur GLPI, sur la page d'import des alertes EDR ; bloc de reglage du connecteur.
check "front/securityincidentedrimport.php (detections ESET PROTECT)" "$P/securityincidentedrimport.php"
check "front/config.php?tab=connectors (connecteur ESET PROTECT)" "$P/config.php?tab=connectors"
