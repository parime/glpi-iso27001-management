# shellcheck shell=bash
# Issue #1443 : onglet « SBOM et VEX » de la fiche Fournisseur (SBOM et VEX recus). Voir : lecture du
# plugin ET fournisseur visible (droit natif « contact_enterprise » et entite) ; importer, declarer,
# rattacher a un logiciel, supprimer : mise a jour du plugin en plus.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables), apres
# 1040-supplier-security.sh (fournisseur de A et droit de lecture des fournisseurs).
supplier_sbom_post() { # donnees
  code -d "$1&_glpi_csrf_token=$(csrf)" "$P/productsbom.form.php"
}
SSBOM_TAB=oui; SSBOM_A=302; SSBOM_B=302
case $ROLE in
  none)    SSBOM_TAB=non; SSBOM_A=403; SSBOM_B=403 ;;
  general) SSBOM_A=403; SSBOM_B=403 ;;
  reader)  SSBOM_A=403; SSBOM_B=403 ;;
  limited) SSBOM_B=404 ;;
esac
if [ "$ROLE" != general ]; then
  contains "fiche Fournisseur de A, onglet SBOM et VEX : composant" "Composant SBOM fournisseur A" $SSBOM_TAB \
    "$(tab Supplier 'GlpiPlugin%5CGrcmanager%5CProductSbom$1' "$(id supplier_tab)")"
fi
contains "fiche Fournisseur de B, onglet SBOM et VEX : composant" "Composant SBOM fournisseur B" $SEE_B \
  "$(tab Supplier 'GlpiPlugin%5CGrcmanager%5CProductSbom$1' "$(id supplier_sbom_B)")"
expect "declaration VEX pour le fournisseur de A" $SSBOM_A \
  "$(supplier_sbom_post "declare=1&suppliers_id=$(id supplier_tab)&vulnerability_id=CVE-2024-1444&status=affected")"
expect "declaration VEX pour le fournisseur de B" $SSBOM_B \
  "$(supplier_sbom_post "declare=1&suppliers_id=$(id supplier_sbom_B)&vulnerability_id=CVE-2024-1444&status=affected")"
if [ "$ROLE" = limited ]; then
  expect "rattacher le SBOM du fournisseur de B a un logiciel" 404 \
    "$(supplier_sbom_post "link_software=1&sboms_id=$(id supplier_sbom_B_sbom)&softwares_id=1")"
  expect "suppression d'une declaration VEX du fournisseur de B" 404 \
    "$(supplier_sbom_post "delete_statement=1&statements_id=$(id supplier_sbom_B_vex)")"
  expect "suppression du SBOM du fournisseur de B" 404 \
    "$(supplier_sbom_post "delete_sbom=1&sboms_id=$(id supplier_sbom_B_sbom)")"
  expect "declaration VEX fournisseur sans jeton CSRF" 403 \
    "$(code -d "declare=1&suppliers_id=$(id supplier_tab)&vulnerability_id=CVE-2024-1444&status=affected" "$P/productsbom.form.php")"
fi
