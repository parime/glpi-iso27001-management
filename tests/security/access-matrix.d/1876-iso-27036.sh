# shellcheck shell=bash
# Issue #1876 : registre ISO/IEC 27036 (front/iso27036requirement.php, sa fiche, ses exports) et etapes
# d'un fournisseur (front/iso27036supplier.form.php, onglet Securite de la fiche Fournisseur). Droits des
# risques fournisseurs, dans l'entite du registre ou du fournisseur.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/iso27036requirement.php front/iso27036requirement.export.php?format=csv \
  front/iso27036requirement.export.php?format=pdf front/iso27036requirement.export.php?format=suppliers \
  "front/iso27036requirement.form.php?id=$(id iso27036_A)"
ISO36_TAB='GlpiPlugin%5CGrcmanager%5CSupplierSecurityTab$1'
SEE_ISO36=oui
EDIT_ISO36=403
EDIT_ISO36_B=403
CONFIG_ISO36=403
case $ROLE in
  none|general) SEE_ISO36=non ;;
  limited) EDIT_ISO36=302 ;;
  admin) EDIT_ISO36=302; EDIT_ISO36_B=302 ;;
esac
# Reglages du plugin : droit de modifier la configuration (plugin_grcmanager), comme les autres blocs.
case $ROLE in limited|general|admin) CONFIG_ISO36=302 ;; esac
contains "etapes 27036 : note du fournisseur de A" "Note 27036 A" $SEE_ISO36 \
  "$(tab Supplier "$ISO36_TAB" "$(id iso27036_supplier_A)")"
contains "etapes 27036 : note du fournisseur de B" "Note 27036 B" $SEE_B \
  "$(tab Supplier "$ISO36_TAB" "$(id iso27036_supplier_B)")"
iso36_list=$(body "$P/iso27036requirement.php")
contains "registre 27036 : fournisseur de A" "Fournisseur 27036 A" $SEE_ISO36 "$iso36_list"
contains "registre 27036 : fournisseur de B" "Fournisseur 27036 B" $SEE_B "$iso36_list"
contains "export 27036 : registre de B" "registre-27036-B" $SEE_B \
  "$(body "$P/iso27036requirement.export.php?format=csv&entities_id=$(id iso27036_entity_B)")"
contains "export 27036 : fournisseur de B" "Fournisseur 27036 B" $SEE_B \
  "$(body "$P/iso27036requirement.export.php?format=suppliers")"
# Memes valeurs que le jeu de donnees : l'etat ne change pas.
iso36_steps() {
  code -d "save_steps=1&suppliers_id=$(id "iso27036_supplier_$1")&states%5B2-7.1%5D=partial&notes%5B2-7.1%5D=Note%2027036%20$1&_glpi_csrf_token=$(csrf)" "$P/iso27036supplier.form.php"
}
iso36_point() {
  code -d "update=1&id=$(id "iso27036_$1")&justification=registre-27036-$1&_glpi_csrf_token=$(csrf)" "$P/iso27036requirement.form.php"
}
expect "etapes 27036 du fournisseur de A : enregistrer" $EDIT_ISO36 "$(iso36_steps A)"
expect "etapes 27036 du fournisseur de B : enregistrer" $EDIT_ISO36_B "$(iso36_steps B)"
expect "point 27036 de A : modifier" $EDIT_ISO36 "$(iso36_point A)"
expect "point 27036 de B : modifier" $EDIT_ISO36_B "$(iso36_point B)"
expect "configuration : entites 27036" $CONFIG_ISO36 \
  "$(code -d "update_iso27036_entities=1&iso27036_followed%5B$(id iso27036_entity_A)%5D=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
case $ROLE in
  limited|admin)
    expect "point 27036 de B : fiche" "$DENY" "$(code "$P/iso27036requirement.form.php?id=$(id iso27036_B)")"
    ;;
esac
if [ "$ROLE" = limited ]; then
  expect "etapes 27036 sans jeton CSRF" 403 \
    "$(code -d "save_steps=1&suppliers_id=$(id iso27036_supplier_A)" "$P/iso27036supplier.form.php")"
fi
