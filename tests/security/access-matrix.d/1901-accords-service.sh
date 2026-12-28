# shellcheck shell=bash
# Issue #1901 : accords, rapports et revues de service (Assistance > Accords de service). Lecture avec le
# droit de la rubrique Reglementations, dans les entites de la session : un client ne voit jamais les
# donnees d'un autre. Ecriture avec le droit de modifier l'element, jeton CSRF verifie par GLPI. Un
# rapport emis ne se modifie plus, meme par le super-admin.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/serviceagreement.php
readable front/servicereport.php
readable front/servicereview.php
see_sa=oui; [ "$ROLE" = none ] && see_sa=non
sa_list=$(curl -s -c "$JAR" -b "$JAR" "$P/serviceagreement.php")
contains "accords de service : client A" "Accord de service fictif securite A" $see_sa "$sa_list"
contains "accords de service : client B" "Accord de service fictif securite B" $SEE_B "$sa_list"
sa_list=$(curl -s -c "$JAR" -b "$JAR" "$P/servicereport.php")
contains "rapports de service : client B" "Rapport de service fictif securite B" $SEE_B "$sa_list"
sa_list=$(curl -s -c "$JAR" -b "$JAR" "$P/servicereview.php")
contains "revues de service : client B" "Revue de service fictive securite B" $SEE_B "$sa_list"
contains "onglet Rapports de l'accord de A" "Rapport de service fictif securite A" $see_sa \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CServiceAgreement' 'GlpiPlugin%5CGrcmanager%5CServiceReport$1' "$(id serviceagreement_A)")"
contains "onglet Rapports de l'accord de B" "Rapport de service fictif securite B" $SEE_B \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CServiceAgreement' 'GlpiPlugin%5CGrcmanager%5CServiceReport$1' "$(id serviceagreement_B)")"
contains "onglet Revues de l'accord de B" "Revue de service fictive securite B" $SEE_B \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CServiceAgreement' 'GlpiPlugin%5CGrcmanager%5CServiceReview$1' "$(id serviceagreement_B)")"
sa_a=200; [ "$ROLE" = none ] && sa_a=403
sa_b=403; [ "$ROLE" = admin ] && sa_b=200
expect "front/serviceagreement.form.php : accord de A" $sa_a "$(code "$P/serviceagreement.form.php?id=$(id serviceagreement_A)")"
expect "front/serviceagreement.form.php : accord de B" $sa_b "$(code "$P/serviceagreement.form.php?id=$(id serviceagreement_B)")"
expect "front/servicereport.form.php : rapport de A" $sa_a "$(code "$P/servicereport.form.php?id=$(id servicereport_A)")"
expect "front/servicereport.form.php : rapport de B" $sa_b "$(code "$P/servicereport.form.php?id=$(id servicereport_B)")"
expect "front/servicereview.form.php : revue de A" $sa_a "$(code "$P/servicereview.form.php?id=$(id servicereview_A)")"
expect "front/servicereview.form.php : revue de B" $sa_b "$(code "$P/servicereview.form.php?id=$(id servicereview_B)")"
expect "front/servicereport.pdf.php : PDF du rapport de A" $sa_a "$(code "$P/servicereport.pdf.php?id=$(id servicereport_A)")"
expect "front/servicereport.pdf.php : PDF du rapport de B" $sa_b "$(code "$P/servicereport.pdf.php?id=$(id servicereport_B)")"
expect "front/servicereview.pdf.php : PDF de la revue de A" $sa_a "$(code "$P/servicereview.pdf.php?id=$(id servicereview_A)")"
expect "front/servicereview.pdf.php : PDF de la revue de B" $sa_b "$(code "$P/servicereview.pdf.php?id=$(id servicereview_B)")"
expect "front/serviceagreement.form.php : ajout sans jeton CSRF" 403 \
  "$(code -d "add=1&name=x&entities_id=$(id a)" "$P/serviceagreement.form.php")"
expect "front/servicereport.form.php : emission sans jeton CSRF" 403 \
  "$(code -d "issue=1&id=$(id servicereport_A)" "$P/servicereport.form.php")"
expect "front/servicereview.form.php : cloture sans jeton CSRF" 403 \
  "$(code -d "close_review=1&id=$(id servicereview_A)" "$P/servicereview.form.php")"
expect "front/servicereport.form.php : modification d'un rapport emis" 403 \
  "$(code -d "update=1&id=$(id servicereport_issued_A)&comment=x&_glpi_csrf_token=$(csrf)" "$P/servicereport.form.php")"
expect "front/servicereport.form.php : suppression d'un rapport emis" 403 \
  "$(code -d "purge=1&id=$(id servicereport_issued_A)&_glpi_csrf_token=$(csrf)" "$P/servicereport.form.php")"
case $ROLE in
  none|reader)
    expect "front/serviceagreement.form.php : ajout sans le droit de creer" 403 \
      "$(code -d "add=1&name=x&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$P/serviceagreement.form.php")"
    expect "front/servicereport.form.php : emission sans le droit de modifier" 403 \
      "$(code -d "issue=1&id=$(id servicereport_A)&_glpi_csrf_token=$(csrf)" "$P/servicereport.form.php")"
    expect "front/servicereview.form.php : cloture sans le droit de modifier" 403 \
      "$(code -d "close_review=1&id=$(id servicereview_A)&_glpi_csrf_token=$(csrf)" "$P/servicereview.form.php")" ;;
  limited|general)
    expect "front/serviceagreement.form.php : service ajoute a l'accord de B" 403 \
      "$(code -d "add_service=1&id=$(id serviceagreement_B)&appliances_id=1&_glpi_csrf_token=$(csrf)" "$P/serviceagreement.form.php")"
    expect "front/servicereport.form.php : emission du rapport de B" 403 \
      "$(code -d "issue=1&id=$(id servicereport_B)&_glpi_csrf_token=$(csrf)" "$P/servicereport.form.php")"
    expect "front/servicereview.form.php : cloture de la revue de B" 403 \
      "$(code -d "close_review=1&id=$(id servicereview_B)&_glpi_csrf_token=$(csrf)" "$P/servicereview.form.php")" ;;
esac
