# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #2007 : filtre des mesures bloquees (valeur hors liste ignoree) et alerte des licences.
check "front/controlblocker.php filtree" "$P/controlblocker.php?category=nonconformity&sort=code&order=ASC"
check "front/controlblocker.php, categorie hors liste" "$P/controlblocker.php?category=%22%3E%3Cimg%20src%3Dx%3E"
check "front/config.php, onglet Parc (alerte des licences)" "$P/config.php?tab=assets"
