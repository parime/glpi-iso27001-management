# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1823 : auteur, valeurs de l'historique et message de connexion pieges (activite d'un compte).
check "front/accountactivity.php (activite du gestionnaire)" "$P/accountactivity.php?users_id=$(id manager)"
