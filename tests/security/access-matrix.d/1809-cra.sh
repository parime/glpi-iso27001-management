# shellcheck shell=bash
# Issue #1809 : produits du Cyber Resilience Act (sous-page de Reglementations). Lecture avec le droit
# de la rubrique, dans les entites de la session ; ecriture avec le droit de creer ou modifier, jeton
# CSRF verifie par GLPI. L'evaluation de l'Annexe I (front/craassessment.form.php) exige le droit de
# modifier le produit, entite comprise.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/craproduct.php
see_cra=oui; [ "$ROLE" = none ] && see_cra=non
# Onglet de l'application : il faut aussi lire les applications (pas le profil general).
see_cra_tab=non; case $ROLE in reader|limited|admin) see_cra_tab=oui ;; esac
cra_list=$(curl -s -c "$JAR" -b "$JAR" "$P/craproduct.php")
contains "registre CRA : produit de A" "Produit CRA fictif securite A" $see_cra "$cra_list"
contains "registre CRA : produit de B" "Produit CRA fictif securite B" $SEE_B "$cra_list"
contains "onglet CRA de l'application de A" "Produit CRA fictif securite A" $see_cra_tab \
  "$(tab Appliance 'GlpiPlugin%5CGrcmanager%5CCraProduct$1' "$(id craproduct_appliance_A)")"
contains "onglet CRA de l'application de B" "Produit CRA fictif securite B" $SEE_B \
  "$(tab Appliance 'GlpiPlugin%5CGrcmanager%5CCraProduct$1' "$(id craproduct_appliance_B)")"
contains "onglet Evaluation de l'Annexe I du produit de A" "SBOM partiel securite" $see_cra \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CCraProduct' 'GlpiPlugin%5CGrcmanager%5CCraAssessment$1' "$(id craproduct_A)")"
contains "onglet Evaluation de l'Annexe I du produit de B" "II.8" $SEE_B \
  "$(tab 'GlpiPlugin%5CGrcmanager%5CCraProduct' 'GlpiPlugin%5CGrcmanager%5CCraAssessment$1' "$(id craproduct_B)")"
case $ROLE in
  none)
    expect "front/craproduct.form.php : fiche du produit de A : sans droit" 403 "$(code "$P/craproduct.form.php?id=$(id craproduct_A)")" ;;
  reader|limited|general)
    expect "front/craproduct.form.php : fiche du produit de A" 200 "$(code "$P/craproduct.form.php?id=$(id craproduct_A)")"
    expect "front/craproduct.form.php : fiche du produit de B (autre entite)" 403 "$(code "$P/craproduct.form.php?id=$(id craproduct_B)")" ;;
  admin)
    expect "front/craproduct.form.php : fiche du produit de B : super-admin" 200 "$(code "$P/craproduct.form.php?id=$(id craproduct_B)")" ;;
esac
expect "front/craproduct.form.php : ajout d'un produit sans jeton CSRF" 403 \
  "$(code -d "add=1&name=x&entities_id=$(id a)" "$P/craproduct.form.php")"
expect "front/craassessment.form.php : ouverte directement (GET)" 400 "$(code "$P/craassessment.form.php")"
expect "front/craassessment.form.php : evaluation sans jeton CSRF" 403 \
  "$(code -d "plugin_grcmanager_craproducts_id=$(id craproduct_A)&assessment%5BII.1%5D%5Bstatus%5D=compliant" "$P/craassessment.form.php")"
case $ROLE in
  none|reader)
    expect "front/craproduct.form.php : ajout d'un produit sans le droit de creer" 403 \
      "$(code -d "add=1&name=x&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$P/craproduct.form.php")"
    expect "front/craproduct.form.php : suppression du produit de A sans le droit" 403 \
      "$(code -d "purge=1&id=$(id craproduct_A)&_glpi_csrf_token=$(csrf)" "$P/craproduct.form.php")"
    expect "front/craassessment.form.php : evaluation du produit de A sans le droit de modifier" 403 \
      "$(code -d "plugin_grcmanager_craproducts_id=$(id craproduct_A)&assessment%5BII.1%5D%5Bstatus%5D=compliant&_glpi_csrf_token=$(csrf)" "$P/craassessment.form.php")" ;;
  limited|general)
    expect "front/craproduct.form.php : suppression du produit de B (autre entite)" 403 \
      "$(code -d "purge=1&id=$(id craproduct_B)&_glpi_csrf_token=$(csrf)" "$P/craproduct.form.php")"
    expect "front/craassessment.form.php : evaluation du produit de B (autre entite)" 403 \
      "$(code -d "plugin_grcmanager_craproducts_id=$(id craproduct_B)&assessment%5BII.1%5D%5Bstatus%5D=compliant&_glpi_csrf_token=$(csrf)" "$P/craassessment.form.php")" ;;
esac
