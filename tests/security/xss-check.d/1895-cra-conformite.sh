# shellcheck shell=bash
# Fragment charge par xss-check.sh (memes fonctions et variables).
# Issue #1895 : textes pieges de la mise en conformite d'un produit CRA, dans ses trois onglets.
for cc_class in CraConformity CraTechnicalFile CraDeclaration; do
  check "onglet $cc_class (produit CRA piege)" \
    "$(tab 'GlpiPlugin%5CGrcmanager%5CCraProduct' "GlpiPlugin%5CGrcmanager%5C$cc_class\$1" "$(xid craproduct_xss)")"
done
