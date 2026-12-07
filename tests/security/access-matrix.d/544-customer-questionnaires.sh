# shellcheck shell=bash
# Issue #544 : reponses aux questionnaires des clients. Lecture avec le droit general du plugin, dans
# les entites de la session ; ecriture avec le droit de creer ou modifier, jeton CSRF verifie par
# GLPI. Le profil sans droit n'y a pas acces, ni dans l'onglet du fournisseur.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/questionnaireanswer.php front/customerquestionnaire.php
case $ROLE in
  general) expect "front/questionnaireanswer.php : droit general du plugin" 200 "$(code "$P/questionnaireanswer.php")" ;;
  limited) expect "front/customerquestionnaire.php : gestionnaire" 200 "$(code "$P/customerquestionnaire.php")" ;;
esac
see_cq=oui; [ "$ROLE" = none ] && see_cq=non
qa_list=$(curl -s -c "$JAR" -b "$JAR" "$P/questionnaireanswer.php")
contains "bibliotheque : reponse de A" "Reponse fictive securite A" $see_cq "$qa_list"
contains "bibliotheque : reponse de B" "Reponse fictive securite B" $SEE_B "$qa_list"
cq_list=$(curl -s -c "$JAR" -b "$JAR" "$P/customerquestionnaire.php")
contains "questionnaires clients : celui de A" "Questionnaire client fictif securite A" $see_cq "$cq_list"
contains "questionnaires clients : celui de B" "Questionnaire client fictif securite B" $SEE_B "$cq_list"
supplier_tab=$(tab Supplier 'GlpiPlugin%5CGrcmanager%5CCustomerQuestionnaire$1' "$(id supplier)")
# La fiche Fournisseur demande le droit natif contact_enterprise, que le profil general n'a pas
# (setup.d/1040-supplier-security.php) : l'onglet ne lui montre rien, comme la fiche elle-meme.
see_cq_tab=$see_cq; [ "$ROLE" = general ] && see_cq_tab=non
contains "onglet Questionnaires clients du fournisseur : celui de A" "Questionnaire client fictif securite A" $see_cq_tab "$supplier_tab"
contains "onglet Questionnaires clients du fournisseur : celui de B" "Questionnaire client fictif securite B" $SEE_B "$supplier_tab"
case $ROLE in
  none)
    expect "front/questionnaireanswer.form.php : reponse de A : sans droit" 403 \
      "$(code "$P/questionnaireanswer.form.php?id=$(id qanswer_A)")"
    expect "front/customerquestionnaire.form.php : questionnaire de A : sans droit" 403 \
      "$(code "$P/customerquestionnaire.form.php?id=$(id cquestionnaire_A)")"
    expect "front/customerquestionnaireanswer.php : reponses de A : sans droit" 403 \
      "$(code "$P/customerquestionnaireanswer.php?id=$(id cquestionnaire_A)")"
    expect "front/customerquestionnairefile.php : export de A : sans droit" 403 \
      "$(code "$P/customerquestionnairefile.php?id=$(id cquestionnaire_A)&export=1")" ;;
  reader|limited|general)
    expect "front/questionnaireanswer.form.php : reponse de A" 200 "$(code "$P/questionnaireanswer.form.php?id=$(id qanswer_A)")"
    expect "front/questionnaireanswer.form.php : reponse de B (autre entite)" 403 \
      "$(code "$P/questionnaireanswer.form.php?id=$(id qanswer_B)")"
    expect "front/customerquestionnaire.form.php : questionnaire de A" 200 \
      "$(code "$P/customerquestionnaire.form.php?id=$(id cquestionnaire_A)")"
    expect "front/customerquestionnaire.form.php : questionnaire de B (autre entite)" 403 \
      "$(code "$P/customerquestionnaire.form.php?id=$(id cquestionnaire_B)")"
    expect "front/customerquestionnaireanswer.php : reponses de A" 200 \
      "$(code "$P/customerquestionnaireanswer.php?id=$(id cquestionnaire_A)")"
    expect "front/customerquestionnaireanswer.php : reponses de B (autre entite)" 403 \
      "$(code "$P/customerquestionnaireanswer.php?id=$(id cquestionnaire_B)")"
    expect "front/customerquestionnairefile.php : export de A" 200 \
      "$(code "$P/customerquestionnairefile.php?id=$(id cquestionnaire_A)&export=1")"
    expect "front/customerquestionnairefile.php : export de B (autre entite)" 403 \
      "$(code "$P/customerquestionnairefile.php?id=$(id cquestionnaire_B)&export=1")" ;;
  admin)
    expect "front/customerquestionnaire.form.php : questionnaire de B : super-admin" 200 \
      "$(code "$P/customerquestionnaire.form.php?id=$(id cquestionnaire_B)")"
    expect "front/customerquestionnaireanswer.php : reponses de B : super-admin" 200 \
      "$(code "$P/customerquestionnaireanswer.php?id=$(id cquestionnaire_B)")" ;;
esac
expect "front/questionnaireanswer.form.php : ajout d'une reponse sans jeton CSRF" 403 \
  "$(code -d "add=1&name=x&answer=y&entities_id=$(id a)" "$P/questionnaireanswer.form.php")"
expect "front/customerquestionnaireanswer.php : enregistrement sans jeton CSRF" 403 \
  "$(code -d "save=1&id=$(id cquestionnaire_A)&rows[$(id cquestion_A)][response]=x" "$P/customerquestionnaireanswer.php")"
case $ROLE in
  none|reader)
    expect "front/questionnaireanswer.form.php : ajout d'une reponse sans le droit de creer" 403 \
      "$(code -d "add=1&name=x&answer=y&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$P/questionnaireanswer.form.php")"
    expect "front/customerquestionnaireanswer.php : reponses de A sans le droit de modifier" 403 \
      "$(code -d "save=1&id=$(id cquestionnaire_A)&rows[$(id cquestion_A)][response]=x&_glpi_csrf_token=$(csrf)" "$P/customerquestionnaireanswer.php")"
    expect "front/customerquestionnairefile.php : import sans le droit de modifier" 403 \
      "$(code -d "upload=1&id=$(id cquestionnaire_A)&_glpi_csrf_token=$(csrf)" "$P/customerquestionnairefile.php")" ;;
  limited|general)
    expect "front/customerquestionnaireanswer.php : reponses de B (autre entite)" 403 \
      "$(code -d "save=1&id=$(id cquestionnaire_B)&rows[$(id cquestion_B)][response]=x&_glpi_csrf_token=$(csrf)" "$P/customerquestionnaireanswer.php")"
    expect "front/questionnaireanswer.form.php : suppression de la reponse de B (autre entite)" 403 \
      "$(code -d "purge=1&id=$(id qanswer_B)&_glpi_csrf_token=$(csrf)" "$P/questionnaireanswer.form.php")" ;;
esac
