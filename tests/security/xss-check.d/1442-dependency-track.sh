# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1442 : composant, projet et regle Dependency-Track pieges sur l'application de A.
check "onglet SBOM et VEX d'une application (Dependency-Track)" \
  "$(tab Appliance 'GlpiPlugin%5CGrcmanager%5CProductSbom$1' "$(id appliance_A)")"
check "front/parkvulnerability.php (Dependency-Track)" "$P/parkvulnerability.php"
