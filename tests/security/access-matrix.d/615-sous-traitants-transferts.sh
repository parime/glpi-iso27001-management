# shellcheck shell=bash
# Issue #615 : sous-traitants ultérieurs et évaluations des transferts hors EEE. Lecture avec le droit
# « Protection des données personnelles » (registre des traitements), dans les entités de la session ;
# écriture avec le droit de créer ou modifier, jeton CSRF vérifié par GLPI. Les profils sans ce droit
# (sans droit, sans registres sensibles) n'y ont pas accès, ni dans l'onglet Sécurité du fournisseur.
# Fragment chargé par tests/security/access-matrix.sh (mêmes fonctions et variables).
readable front/transferassessment.php front/subprocessor.php
see_gdpr=oui; case $ROLE in none|general) see_gdpr=non ;; esac
transfer_list=$(curl -s -c "$JAR" -b "$JAR" "$P/transferassessment.php")
contains "transferts hors EEE : évaluation de A" "Evaluation transfert securite A" $see_gdpr "$transfer_list"
contains "transferts hors EEE : évaluation de B" "Evaluation transfert securite B" $SEE_B "$transfer_list"
sub_list=$(curl -s -c "$JAR" -b "$JAR" "$P/subprocessor.php")
contains "sous-traitants ultérieurs : celui de A" "Sous-traitant ulterieur securite A" $see_gdpr "$sub_list"
contains "sous-traitants ultérieurs : celui de B" "Sous-traitant ulterieur securite B" $SEE_B "$sub_list"
supplier_tab=$(tab Supplier 'GlpiPlugin%5CGrcmanager%5CSupplierSecurityTab$1' "$(id supplier_tab)")
contains "fiche Fournisseur, onglet Sécurité : sous-traitant ultérieur de A" \
  "Sous-traitant ulterieur securite A" $see_gdpr "$supplier_tab"
contains "fiche Fournisseur, onglet Sécurité : sous-traitant ultérieur de B" \
  "Sous-traitant ulterieur securite B" $SEE_B "$supplier_tab"
contains "onglet Transferts hors EEE du traitement de A" "Evaluation transfert securite A" $see_gdpr \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CProcessingActivity' 'GlpiPlugin%5CGrcmanager%5CTransferAssessment$1' "$(id processing_A)")"
case $ROLE in
  none|general)
    expect "front/transferassessment.form.php : fiche de A sans le droit RGPD" 403 \
      "$(code "$P/transferassessment.form.php?id=$(id transfer_A)")"
    expect "front/subprocessor.form.php : fiche de A sans le droit RGPD" 403 \
      "$(code "$P/subprocessor.form.php?id=$(id subprocessor_A)")"
    expect "front/transferassessment.report.php : rapport PDF sans le droit RGPD" 403 \
      "$(code "$P/transferassessment.report.php?id=$(id transfer_A)")" ;;
  reader|limited)
    expect "front/transferassessment.form.php : fiche de A" 200 "$(code "$P/transferassessment.form.php?id=$(id transfer_A)")"
    expect "front/transferassessment.form.php : fiche de B (autre entité)" 403 \
      "$(code "$P/transferassessment.form.php?id=$(id transfer_B)")"
    expect "front/subprocessor.form.php : fiche de A" 200 "$(code "$P/subprocessor.form.php?id=$(id subprocessor_A)")"
    expect "front/subprocessor.form.php : fiche de B (autre entité)" 403 \
      "$(code "$P/subprocessor.form.php?id=$(id subprocessor_B)")"
    expect "front/transferassessment.report.php : rapport PDF de A" 200 \
      "$(code "$P/transferassessment.report.php?id=$(id transfer_A)")"
    expect "front/transferassessment.report.php : rapport PDF de B (autre entité)" 403 \
      "$(code "$P/transferassessment.report.php?id=$(id transfer_B)")" ;;
  admin)
    expect "front/transferassessment.form.php : fiche de B : super-admin" 200 \
      "$(code "$P/transferassessment.form.php?id=$(id transfer_B)")" ;;
esac
expect "front/transferassessment.form.php : ajout sans jeton CSRF" 403 \
  "$(code -d "add=1&name=x&destination_country=IN" "$P/transferassessment.form.php")"
expect "front/subprocessor.form.php : ajout sans jeton CSRF" 403 \
  "$(code -d "add=1&name=x&suppliers_id=$(id supplier_tab)" "$P/subprocessor.form.php")"
case $ROLE in
  none|general|reader)
    expect "front/transferassessment.form.php : ajout sans le droit de créer" 403 \
      "$(code -d "add=1&name=x&destination_country=IN&_glpi_csrf_token=$(csrf)" "$P/transferassessment.form.php")"
    expect "front/subprocessor.form.php : suppression de A sans le droit" 403 \
      "$(code -d "purge=1&id=$(id subprocessor_A)&_glpi_csrf_token=$(csrf)" "$P/subprocessor.form.php")" ;;
  limited)
    expect "front/transferassessment.form.php : suppression de B (autre entité)" 403 \
      "$(code -d "purge=1&id=$(id transfer_B)&_glpi_csrf_token=$(csrf)" "$P/transferassessment.form.php")"
    expect "front/subprocessor.form.php : modification de B (autre entité)" 403 \
      "$(code -d "update=1&id=$(id subprocessor_B)&name=x&_glpi_csrf_token=$(csrf)" "$P/subprocessor.form.php")" ;;
esac
