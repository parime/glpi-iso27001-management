# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1813 : carte SecNumCloud (activee par setup.d/1813-secnumcloud.php) et reglage de sa
# perspective, avec les referentiels personnalises pieges du jeu de donnees.
check "front/referentiels.php avec la carte SecNumCloud" "$P/referentiels.php"
check "configuration, onglet frameworks avec le reglage SecNumCloud" "$P/config.php?tab=frameworks"
check "onglet Securite du fournisseur piege : qualification SecNumCloud" \
  "$(tab Supplier 'GlpiPlugin%5CGrcmanager%5CSupplierSecurityTab$1' "$(xid supplier)")"
