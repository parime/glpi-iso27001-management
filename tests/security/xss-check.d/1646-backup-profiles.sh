# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1646 : profil de sauvegarde au nom piege (configuration, page de couverture des sauvegardes).
check "front/config.php?tab=assets (profils de sauvegarde)" "$P/config.php?tab=assets"
check "front/backupcoverage.php (profils de sauvegarde)"    "$P/backupcoverage.php"
