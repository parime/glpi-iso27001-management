# shellcheck shell=bash
# Issue #875 : posture externe passive des fournisseurs. Bloc de l'onglet Securite de la fiche
# Fournisseur (droits et entites des risques fournisseurs), envois de front/supplierposture.php
# refuses sans le droit de modifier les risques fournisseurs, reglage de l'onglet Connecteurs
# reserve a qui modifie la configuration (connexions sortantes). Aucune lecture reseau : la
# fonction reste desactivee (etat par defaut), seul le domaine est enregistre.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
POSTURE_TAB='GlpiPlugin%5CGrcmanager%5CSupplierSecurityTab$1'
posture_tab=$(tab Supplier "$POSTURE_TAB" "$(id supplier_tab)")
SEE_POSTURE=oui
EDIT_POSTURE=403
POSTURE_CONFIG=403
case $ROLE in
  none|general) SEE_POSTURE=non ;;
  limited) EDIT_POSTURE=302 ;;
  admin) EDIT_POSTURE=302; POSTURE_CONFIG=302 ;;
esac
contains "fiche Fournisseur, onglet Securite : posture externe" 'id="grc-supplier-posture"' $SEE_POSTURE "$posture_tab"
contains "fiche Fournisseur, onglet Securite : domaine du fournisseur de A" "posture-a.example" $SEE_POSTURE "$posture_tab"
contains "fiche Fournisseur, onglet Securite : ecart du certificat" 'data-finding="tls_untrusted"' $SEE_POSTURE "$posture_tab"
# Domaine identique a celui du jeu de donnees : l'etat ne change pas.
expect "front/supplierposture.php : enregistrer le domaine" $EDIT_POSTURE \
  "$(code -d "save_posture_domain=1&suppliers_id=$(id supplier_tab)&domain=posture-a.example&_glpi_csrf_token=$(csrf)" "$P/supplierposture.php")"
if [ "$ROLE" = limited ]; then
  expect "front/supplierposture.php : enregistrer sans jeton CSRF" 403 \
    "$(code -d "save_posture_domain=1&suppliers_id=$(id supplier_tab)&domain=posture-a.example" "$P/supplierposture.php")"
fi
# Valeurs par defaut (desactivee, 20 domaines) : l'etat du jeu de donnees ne change pas.
expect "configuration, Connecteurs : regler la posture externe des fournisseurs" $POSTURE_CONFIG \
  "$(code -d "save_supplier_posture=1&supplier_posture_enabled=0&supplier_posture_budget=20&_glpi_csrf_token=$(csrf)" "$P/config.php")"
