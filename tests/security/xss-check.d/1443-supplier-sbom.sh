# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1443 : SBOM et declaration VEX pieges pour le fournisseur de A.
check "onglet SBOM et VEX d'un fournisseur" \
  "$(tab Supplier 'GlpiPlugin%5CGrcmanager%5CProductSbom$1' "$(id supplier_tab)")"
