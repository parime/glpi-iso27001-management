# shellcheck shell=bash
# Fragment chargé par tests/security/xss-check.sh (mêmes fonctions et variables).
# Issue #615 : champs texte piégés d'un sous-traitant ultérieur et d'une évaluation de transfert.
check "front/transferassessment.php (transferts hors EEE)"   "$P/transferassessment.php"
check "front/transferassessment.form.php (fiche piégée)"     "$P/transferassessment.form.php?id=$(xid transfer_xss)"
check "front/subprocessor.php (sous-traitants ultérieurs)"   "$P/subprocessor.php"
check "front/subprocessor.form.php (fiche piégée)"           "$P/subprocessor.form.php?id=$(xid subprocessor_xss)"
check "onglet Sécurité du fournisseur de A"                  "$(tab Supplier 'GlpiPlugin%5CGrcmanager%5CSupplierSecurityTab$1' "$(id supplier_tab)")"
check "onglet Transferts hors EEE du traitement piégé"       "$(tab 'GlpiPlugin%5CGrcmanager%5CProcessingActivity' 'GlpiPlugin%5CGrcmanager%5CTransferAssessment$1' "$(xid processing)")"
