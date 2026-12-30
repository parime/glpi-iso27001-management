# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1960 : exposition a une fuite (fuite, site et type de donnee pieges).
check "front/breachexposure.form.php" "$P/breachexposure.form.php?id=$(xid breach_exposure)"
check "front/breachexposure.php" "$P/breachexposure.php"
check "onglet Expositions d'un utilisateur" "$(tab User 'GlpiPlugin%5CGrcmanager%5CBreachExposure$1' 2)"
