# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #1867 : motif de la surcharge et piece de securite pieges (onglet Securite du fournisseur, fiche
# de la piece, liste des fournisseurs par niveau).
check "criticite et certifications, onglet Securite du fournisseur" \
  "$(tab Supplier 'GlpiPlugin%5CGrcmanager%5CSupplierSecurityTab$1' "$(id supplier_criticality_A)")"
check "fiche d'une certification de fournisseur" "$P/suppliercertification.form.php?id=$(id supplier_certification_A)"
check "front/suppliercriticality.php" "$P/suppliercriticality.php"
