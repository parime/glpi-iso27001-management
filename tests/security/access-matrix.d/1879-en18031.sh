# shellcheck shell=bash
# Issue #1879 : evaluation RED (EN 18031) des produits du registre CRA. Lecture avec le droit de la
# rubrique, dans les entites de la session ; ecriture avec le droit de modifier le produit, entite
# comprise, jeton CSRF verifie par GLPI.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/redassessment.php
see_red=oui; [ "$ROLE" = none ] && see_red=non
red_list=$(curl -s -c "$JAR" -b "$JAR" "$P/redassessment.php")
contains "liste RED : produit de A" "Produit CRA fictif securite A" $see_red "$red_list"
contains "liste RED : produit de B" "Produit CRA fictif securite B" $SEE_B "$red_list"
red_page=$(curl -s -c "$JAR" -b "$JAR" "$P/redassessment.php?id=$(id craproduct_A)")
contains "evaluation RED du produit de A" "Motif RED securite A" $see_red "$red_page"
red_page=$(curl -s -c "$JAR" -b "$JAR" "$P/redassessment.php?id=$(id craproduct_B)")
contains "evaluation RED du produit de B" "Motif RED securite B" $SEE_B "$red_page"
expect "front/redassessment.form.php : ouverte directement (GET)" 400 "$(code "$P/redassessment.form.php")"
expect "front/redassessment.form.php : saisie sans jeton CSRF" 403 \
  "$(code -d "save_parts=1&plugin_grcmanager_craproducts_id=$(id craproduct_A)" "$P/redassessment.form.php")"
case $ROLE in
  none)
    expect "front/redassessment.php : produit de A sans droit" 403 "$(code "$P/redassessment.php?id=$(id craproduct_A)")" ;;
  reader|limited|general)
    expect "front/redassessment.php : produit de A" 200 "$(code "$P/redassessment.php?id=$(id craproduct_A)")"
    expect "front/redassessment.php : produit de B (autre entite)" 403 "$(code "$P/redassessment.php?id=$(id craproduct_B)")" ;;
  admin)
    expect "front/redassessment.php : produit de B : super-admin" 200 "$(code "$P/redassessment.php?id=$(id craproduct_B)")"
    expect "front/redassessment.php : version inconnue" 404 "$(code "$P/redassessment.php?id=$(id craproduct_A)&version=99")" ;;
esac
case $ROLE in
  none|reader)
    expect "front/redassessment.form.php : produit de A sans le droit de modifier" 403 \
      "$(code -d "save_parts=1&plugin_grcmanager_craproducts_id=$(id craproduct_A)&_glpi_csrf_token=$(csrf)" "$P/redassessment.form.php")" ;;
  limited|general)
    expect "front/redassessment.form.php : produit de B (autre entite)" 403 \
      "$(code -d "approve=1&plugin_grcmanager_craproducts_id=$(id craproduct_B)&_glpi_csrf_token=$(csrf)" "$P/redassessment.form.php")" ;;
esac
