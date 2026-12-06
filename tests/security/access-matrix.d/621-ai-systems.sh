# shellcheck shell=bash
# Issue #621 : registre des systemes d'IA. Lecture avec le droit general du plugin, dans les entites
# de la session ; ecriture avec le droit de creer ou modifier, jeton CSRF verifie par GLPI. Le profil
# sans droit n'y a pas acces, ni dans l'onglet de l'application.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/aisystem.php
case $ROLE in
  general) expect "front/aisystem.php : droit general du plugin" 200 "$(code "$P/aisystem.php")" ;;
  limited) expect "front/aisystem.php : gestionnaire" 200 "$(code "$P/aisystem.php")" ;;
esac
see_ai=oui; [ "$ROLE" = none ] && see_ai=non
# Onglet de l'application : il faut aussi lire les applications (pas le profil general).
see_ai_tab=non; case $ROLE in reader|limited|admin) see_ai_tab=oui ;; esac
ai_list=$(curl -s -c "$JAR" -b "$JAR" "$P/aisystem.php")
contains "registre IA : systeme de A" "Systeme IA fictif securite A" $see_ai "$ai_list"
contains "registre IA : systeme de B" "Systeme IA fictif securite B" $SEE_B "$ai_list"
contains "onglet Systemes d'IA de l'application de A" "Systeme IA fictif securite A" $see_ai_tab \
  "$(tab Appliance 'GlpiPlugin%5CGrcmanager%5CAiSystem$1' "$(id appliance_A)")"
contains "onglet Systemes d'IA de l'application de B" "Systeme IA fictif securite B" $SEE_B \
  "$(tab Appliance 'GlpiPlugin%5CGrcmanager%5CAiSystem$1' "$(id appliance_B)")"
case $ROLE in
  none)
    expect "front/aisystem.form.php : fiche du systeme de A : sans droit" 403 "$(code "$P/aisystem.form.php?id=$(id aisystem_A)")" ;;
  reader|limited|general)
    expect "front/aisystem.form.php : fiche du systeme de A" 200 "$(code "$P/aisystem.form.php?id=$(id aisystem_A)")"
    expect "front/aisystem.form.php : fiche du systeme de B (autre entite)" 403 "$(code "$P/aisystem.form.php?id=$(id aisystem_B)")" ;;
  admin)
    expect "front/aisystem.form.php : fiche du systeme de B : super-admin" 200 "$(code "$P/aisystem.form.php?id=$(id aisystem_B)")" ;;
esac
expect "front/aisystem.form.php : ajout d'un systeme sans jeton CSRF" 403 \
  "$(code -d "add=1&name=x&entities_id=$(id a)" "$P/aisystem.form.php")"
case $ROLE in
  none|reader)
    expect "front/aisystem.form.php : ajout d'un systeme sans le droit de creer" 403 \
      "$(code -d "add=1&name=x&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$P/aisystem.form.php")"
    expect "front/aisystem.form.php : suppression du systeme de A sans le droit" 403 \
      "$(code -d "purge=1&id=$(id aisystem_A)&_glpi_csrf_token=$(csrf)" "$P/aisystem.form.php")" ;;
  limited|general)
    expect "front/aisystem.form.php : suppression du systeme de B (autre entite)" 403 \
      "$(code -d "purge=1&id=$(id aisystem_B)&_glpi_csrf_token=$(csrf)" "$P/aisystem.form.php")" ;;
esac
