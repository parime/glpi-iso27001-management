# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1823 : activite du compte glpi (historique natif, connexion et ordinateur pieges) et compte
# technique exclu piege (bloc de la configuration).
check "front/accountactivity.php (activite piegee de glpi)" "$P/accountactivity.php?users_id=2"
check "front/accountactivity.php (filtre de type piege)" "$P/accountactivity.php?users_id=2&itemtype=%3Csvg%2Fonload%3Dalert(%27xss-canary%27)%3E"
check "front/config.php (compte technique exclu piege)" "$P/config.php?tab=general"
