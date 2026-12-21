# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1446 : composant a licence et derogation rattachee pieges sur l'application de A.
check "onglet SBOM et VEX : licences des composants" \
  "$(tab Appliance 'GlpiPlugin%5CGrcmanager%5CProductSbom$1' "$(id appliance_A)")"
