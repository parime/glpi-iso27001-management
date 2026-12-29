# shellcheck shell=bash
# Issue #1895 : classe, procedure, documentation technique et declaration UE de conformite d'un produit CRA.
# Lecture avec le droit de la rubrique, ecriture avec celui de modifier le produit, entite comprise ; jeton
# CSRF verifie par GLPI.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
CCF="$P/craconformity.form.php"
CCP="$P/cradeclaration.pdf.php"
CC_FK=plugin_grcmanager_craproducts_id
case $ROLE in
  none)            CC_SEE=non; CC_PDF=403; CC_A=403; CC_NOVERSION=403 ;;
  reader)          CC_SEE=oui; CC_PDF=200; CC_A=403; CC_NOVERSION=404 ;;
  limited|general) CC_SEE=oui; CC_PDF=200; CC_A=302; CC_NOVERSION=404 ;;
  admin)           CC_SEE=oui; CC_PDF=200; CC_A=302; CC_NOVERSION=404 ;;
esac
case $ROLE in admin) CC_B=302; CC_PDF_B=200 ;; *) CC_B=403; CC_PDF_B=403 ;; esac
cc_tab() { tab 'GlpiPlugin%5CGrcmanager%5CCraProduct' "GlpiPlugin%5CGrcmanager%5C$1\$1" "$2"; }
contains "onglet Classe et procedure du produit de A" "Motif CRA securite A" $CC_SEE \
  "$(cc_tab CraConformity "$(id craproduct_A)")"
contains "onglet Classe et procedure du produit de B" "Motif CRA securite B" "$SEE_B" \
  "$(cc_tab CraConformity "$(id craproduct_B)")"
contains "onglet Declaration du produit de A" "Fabricant CRA securite A" $CC_SEE \
  "$(cc_tab CraDeclaration "$(id craproduct_A)")"
contains "onglet Declaration du produit de B" "Fabricant CRA securite B" "$SEE_B" \
  "$(cc_tab CraDeclaration "$(id craproduct_B)")"
contains "onglet Documentation technique du produit de A" "Dossier CRA securite A" $CC_SEE \
  "$(cc_tab CraTechnicalFile "$(id craproduct_A)")"
contains "onglet Documentation technique du produit de B" "Dossier CRA securite B" "$SEE_B" \
  "$(cc_tab CraTechnicalFile "$(id craproduct_B)")"
expect "front/cradeclaration.pdf.php : brouillon du produit de A" $CC_PDF "$(code "$CCP?id=$(id craproduct_A)")"
expect "front/cradeclaration.pdf.php : brouillon du produit de B" $CC_PDF_B "$(code "$CCP?id=$(id craproduct_B)")"
expect "front/cradeclaration.pdf.php : version inconnue" $CC_NOVERSION \
  "$(code "$CCP?id=$(id craproduct_A)&version=999")"
expect "front/craconformity.form.php : ouverte directement (GET)" 400 "$(code "$CCF")"
expect "front/craconformity.form.php : sans jeton CSRF" 403 \
  "$(code -d "save_dates=1&$CC_FK=$(id craproduct_A)" "$CCF")"
expect "front/craconformity.form.php : dates du produit de A" $CC_A \
  "$(code -d "save_dates=1&$CC_FK=$(id craproduct_A)&_glpi_csrf_token=$(csrf)" "$CCF")"
expect "front/craconformity.form.php : dates du produit de B" $CC_B \
  "$(code -d "save_dates=1&$CC_FK=$(id craproduct_B)&_glpi_csrf_token=$(csrf)" "$CCF")"
expect "front/craconformity.form.php : approuver la declaration du produit de B" $CC_B \
  "$(code -d "approve=1&$CC_FK=$(id craproduct_B)&_glpi_csrf_token=$(csrf)" "$CCF")"
