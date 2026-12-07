# shellcheck shell=bash
# Fragment charge par tests/security/xss-check.sh (memes fonctions et variables).
# Issue #875 : domaine, emetteur du certificat, enregistrements SPF, DMARC et CAA pieges (posture
# externe dans l'onglet Securite de la fiche Fournisseur) et preuve A.5.19.
check "posture externe, onglet Securite du fournisseur" "$(tab Supplier 'GlpiPlugin%5CGrcmanager%5CSupplierSecurityTab$1' "$(id supplier)")"
check "preuve posture des fournisseurs (A.5.19)"        "$P/control.form.php?id=$(xid control_a519)"
