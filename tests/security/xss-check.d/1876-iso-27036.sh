# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1876 : point ISO/IEC 27036 et note d'etape pieges de A.
check "front/iso27036requirement.php (registre)" "$P/iso27036requirement.php?entities_id=$(id iso27036_entity_A)"
check "front/iso27036requirement.form.php (fiche piegee)" "$P/iso27036requirement.form.php?id=$(id iso27036_A)"
check "etapes ISO/IEC 27036, onglet Securite du fournisseur" \
  "$(tab Supplier 'GlpiPlugin%5CGrcmanager%5CSupplierSecurityTab$1' "$(id iso27036_supplier_A)")"
