# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #862 : etat des services (nom du service et message piege), reglages des services affiches.
check "front/servicestatus.php (service et message pieges)" "$P/servicestatus.php"
check "configuration, Risques et incidents : services affiches (service piege)" "$P/config.php?tab=risks"
