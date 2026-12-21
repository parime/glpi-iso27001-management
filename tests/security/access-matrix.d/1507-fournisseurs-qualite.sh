# shellcheck shell=bash
# Issue #1507 (lot 7) : evaluations qualite des fournisseurs (ISO 9001, 8.4), page
# front/supplierqualityevaluation.php (liste), envoi front/supplierqualityevaluation.form.php et onglet
# « Qualite » de la fiche Fournisseur.
# Les normes du jeu de donnees (SMSI et RGPD) sont remises a la fin.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

SQE_LIST="$BASE/plugins/grcmanager/front/supplierqualityevaluation.php"
SQE_FORM="$BASE/plugins/grcmanager/front/supplierqualityevaluation.form.php"
SQE_TAB='GlpiPlugin%5CGrcmanager%5CSupplierQualityEvaluation$1'

case $ROLE in
  none|reader|limited|general)
    expect "fournisseurs qualite : liste refusee (ISO 9001 inactive)" 403 "$(code "$SQE_LIST")"
    ;;
  admin)
    sqe_standards() {
      local data="update_active_standards=1&_glpi_csrf_token=$(csrf)" s
      for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
      code -d "$data" "$P/config.php"
    }
    expect "fournisseurs qualite : liste refusee au super-admin (ISO 9001 inactive)" 403 "$(code "$SQE_LIST")"
    contains "fournisseurs qualite : pas d'onglet Qualite sans ISO 9001" "Conditions fournisseur qualite A" non \
      "$(tab Supplier "$SQE_TAB" "$(id supplier_quality_A)")"

    expect "fournisseurs qualite : normes actives SMSI, ISO 9001 et RGPD" 302 \
      "$(sqe_standards iso27001 iso9001 gdpr)"
    expect "fournisseurs qualite : liste, super-admin" 200 "$(code "$SQE_LIST")"
    expect "fournisseurs qualite : liste filtree, super-admin" 200 "$(code "$SQE_LIST?status=overdue")"
    contains "fournisseurs qualite : onglet Qualite, super-admin" "Conditions fournisseur qualite A" oui \
      "$(tab Supplier "$SQE_TAB" "$(id supplier_quality_A)")"
    expect "fournisseurs qualite : envoi sans jeton refuse" 403 \
      "$(code -d "suppliers_id=$(id supplier_quality_A)&add_evaluation=1" "$SQE_FORM")"
    sqe_admin_jar=$JAR
    JAR=$(mktemp)

    expect "fournisseurs qualite, profil qualite : connexion" 0 "$(section_only_login iso-fournisseur-qualite; echo $?)"
    list=$(body "$SQE_LIST")
    expect "fournisseurs qualite, profil qualite : liste" 200 "$(code "$SQE_LIST")"
    contains "fournisseurs qualite, profil qualite : fournisseur de A" "Fournisseur qualite A" oui "$list"
    contains "fournisseurs qualite, profil qualite : pas de fournisseur de B" "Fournisseur qualite B" non "$list"
    contains "fournisseurs qualite, profil qualite : onglet de A" "Conditions fournisseur qualite A" oui \
      "$(tab Supplier "$SQE_TAB" "$(id supplier_quality_A)")"
    contains "fournisseurs qualite, profil qualite : onglet de B refuse" "Conditions fournisseur qualite B" non \
      "$(tab Supplier "$SQE_TAB" "$(id supplier_quality_B)")"
    expect "fournisseurs qualite, profil qualite : evaluation de B refusee" 403 \
      "$(code -d "suppliers_id=$(id supplier_quality_B)&add_evaluation=1&_glpi_csrf_token=$(csrf)" "$SQE_FORM")"
    expect "fournisseurs qualite, profil qualite : suppression de B refusee" 403 \
      "$(code -d "suppliers_id=$(id supplier_quality_B)&id=$(id supplier_quality_eval_B)&purge_evaluation=1&_glpi_csrf_token=$(csrf)" "$SQE_FORM")"
    expect "fournisseurs qualite, profil qualite : suppression de B par A refusee" 403 \
      "$(code -d "suppliers_id=$(id supplier_quality_A)&id=$(id supplier_quality_eval_B)&purge_evaluation=1&_glpi_csrf_token=$(csrf)" "$SQE_FORM")"

    expect "fournisseurs qualite, sans norme : connexion" 0 \
      "$(section_only_login iso-fournisseur-qualite-sans-norme; echo $?)"
    expect "fournisseurs qualite, sans norme : liste refusee" 403 "$(code "$SQE_LIST")"
    contains "fournisseurs qualite, sans norme : pas d'onglet" "Conditions fournisseur qualite A" non \
      "$(tab Supplier "$SQE_TAB" "$(id supplier_quality_A)")"

    rm -f "$JAR"
    JAR=$sqe_admin_jar
    expect "fournisseurs qualite : normes actives SMSI et RGPD remises" 302 "$(sqe_standards iso27001 gdpr)"
    ;;
esac
