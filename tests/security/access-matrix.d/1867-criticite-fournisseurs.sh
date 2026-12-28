# shellcheck shell=bash
# Issue #1867 : criticite inherente et certifications des fournisseurs : page
# front/suppliercriticality.php, envois de front/suppliercriticality.form.php, fiche
# front/suppliercertification.form.php, cadres de l'onglet Securite de la fiche Fournisseur et reglage de
# la grille. Droits des risques fournisseurs, dans l'entite du fournisseur.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/suppliercriticality.php
CRIT_TAB='GlpiPlugin%5CGrcmanager%5CSupplierSecurityTab$1'
CRIT_FORM="$P/suppliercriticality.form.php"
CERT_FORM="$P/suppliercertification.form.php"
SEE_CRIT=oui
READ_CRIT=200
EDIT_CRIT=403
EDIT_CRIT_B=403
READ_CRIT_B=403
CONFIG_CRIT=403
case $ROLE in
  none|general) SEE_CRIT=non; READ_CRIT=403 ;;
  limited) EDIT_CRIT=302 ;;
  admin) EDIT_CRIT=302; EDIT_CRIT_B=302; READ_CRIT_B=200 ;;
esac
# Reglages du plugin : droit de modifier la configuration (plugin_grcmanager), comme les autres blocs.
case $ROLE in limited|general|admin) CONFIG_CRIT=302 ;; esac
crit_tab=$(tab Supplier "$CRIT_TAB" "$(id supplier_criticality_A)")
contains "criticite : cadre de l'onglet Securite" 'id="grc-supplier-criticality"' $SEE_CRIT "$crit_tab"
contains "criticite : motif de la surcharge de A" "Motif criticite A" $SEE_CRIT "$crit_tab"
contains "certifications : piece de A" "Certificat criticite A" $SEE_CRIT "$crit_tab"
crit_tab_b=$(tab Supplier "$CRIT_TAB" "$(id supplier_criticality_B)")
contains "criticite : motif de la surcharge de B" "Motif criticite B" $SEE_B "$crit_tab_b"
crit_list=$(body "$P/suppliercriticality.php")
contains "criticite : fournisseur de A dans la liste" "Fournisseur criticite A" $SEE_CRIT "$crit_list"
contains "criticite : fournisseur de B dans la liste" "Fournisseur criticite B" $SEE_B "$crit_list"
expect "certification de A : fiche" $READ_CRIT "$(code "$CERT_FORM?id=$(id supplier_certification_A)")"
expect "certification de B : fiche" $READ_CRIT_B "$(code "$CERT_FORM?id=$(id supplier_certification_B)")"
# Memes valeurs que le jeu de donnees : l'etat ne change pas.
crit_data() {
  echo "save_criticality=1&suppliers_id=$(id "supplier_criticality_$1")&criteria%5Bpersonal_data%5D=3&criteria%5Bsystem_access%5D=3&criteria%5Bsubstitutability%5D=3&tier_override=high&override_reason=Motif%20criticite%20$1"
}
expect "criticite de A : enregistrer" $EDIT_CRIT "$(code -d "$(crit_data A)&_glpi_csrf_token=$(csrf)" "$CRIT_FORM")"
expect "criticite de B : enregistrer" $EDIT_CRIT_B "$(code -d "$(crit_data B)&_glpi_csrf_token=$(csrf)" "$CRIT_FORM")"
expect "criticite de B : appliquer des echeances" $EDIT_CRIT_B \
  "$(code -d "apply_reviews=1&suppliers_id=$(id supplier_criticality_B)&_glpi_csrf_token=$(csrf)" "$CRIT_FORM")"
expect "certification de B : modifier" $EDIT_CRIT_B \
  "$(code -d "update=1&id=$(id supplier_certification_B)&name=Certificat%20criticite%20B&_glpi_csrf_token=$(csrf)" "$CERT_FORM")"
if [ "$ROLE" = limited ]; then
  expect "criticite de A : enregistrer sans jeton CSRF" 403 "$(code -d "$(crit_data A)" "$CRIT_FORM")"
  # Entite de A forgee pour un fournisseur de B.
  expect "certification : ajouter au fournisseur de B" 403 \
    "$(code -d "add=1&suppliers_id=$(id supplier_criticality_B)&type=hds&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$CERT_FORM")"
fi
# Seuils livres, envoyes incomplets : la grille livree est completee, rien ne change.
expect "configuration : grille de criticite des fournisseurs" $CONFIG_CRIT \
  "$(code -d "save_supplier_criticality=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
