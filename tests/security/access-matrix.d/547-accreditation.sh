# shellcheck shell=bash
# Issue #547 : dossiers d'homologation. Lecture avec le droit general du plugin, dans les entites de
# la session ; ecriture avec le droit de creer ou modifier, jeton CSRF verifie par GLPI ; soumission
# avec le droit de modifier le dossier. Le profil sans droit n'y a pas acces, ni dans l'onglet de
# l'application. Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/accreditation.php
case $ROLE in
  general) expect "front/accreditation.php : droit general du plugin" 200 "$(code "$P/accreditation.php")" ;;
  limited) expect "front/accreditation.php : gestionnaire" 200 "$(code "$P/accreditation.php")" ;;
esac
see_acc=oui; [ "$ROLE" = none ] && see_acc=non
# Onglet de l'application : il faut aussi lire les applications (pas le profil general).
see_acc_tab=non; case $ROLE in reader|limited|admin) see_acc_tab=oui ;; esac
acc_list=$(curl -s -c "$JAR" -b "$JAR" "$P/accreditation.php")
contains "homologations : dossier de A" "Homologation fictive securite A" $see_acc "$acc_list"
contains "homologations : dossier de B" "Homologation fictive securite B" $SEE_B "$acc_list"
contains "onglet Homologation de l'application de A" "Homologation fictive securite A" $see_acc_tab \
  "$(tab Appliance 'GlpiPlugin%5CGrcmanager%5CAccreditation$1' "$(id accreditation_appliance_A)")"
contains "onglet Homologation de l'application de B" "Homologation fictive securite B" $SEE_B \
  "$(tab Appliance 'GlpiPlugin%5CGrcmanager%5CAccreditation$1' "$(id accreditation_appliance_B)")"
case $ROLE in
  none)
    expect "front/accreditation.form.php : fiche du dossier de A : sans droit" 403 \
      "$(code "$P/accreditation.form.php?id=$(id accreditation_A)")"
    expect "front/accreditation.pdf.php : dossier PDF de A : sans droit" 403 \
      "$(code "$P/accreditation.pdf.php?id=$(id accreditation_A)")" ;;
  reader|limited|general)
    expect "front/accreditation.form.php : fiche du dossier de A" 200 \
      "$(code "$P/accreditation.form.php?id=$(id accreditation_A)")"
    expect "front/accreditation.form.php : fiche du dossier de B (autre entite)" 403 \
      "$(code "$P/accreditation.form.php?id=$(id accreditation_B)")"
    expect "front/accreditation.pdf.php : dossier PDF de A" 200 \
      "$(code "$P/accreditation.pdf.php?id=$(id accreditation_A)")"
    expect "front/accreditation.pdf.php : dossier PDF de B (autre entite)" 404 \
      "$(code "$P/accreditation.pdf.php?id=$(id accreditation_B)")" ;;
  admin)
    expect "front/accreditation.form.php : fiche du dossier de B : super-admin" 200 \
      "$(code "$P/accreditation.form.php?id=$(id accreditation_B)")"
    expect "front/accreditation.pdf.php : dossier PDF de B : super-admin" 200 \
      "$(code "$P/accreditation.pdf.php?id=$(id accreditation_B)")" ;;
esac
expect "front/accreditation.form.php : ajout d'un dossier sans jeton CSRF" 403 \
  "$(code -d "add=1&name=x&entities_id=$(id a)" "$P/accreditation.form.php")"
case $ROLE in
  none|reader)
    expect "front/accreditation.form.php : ajout d'un dossier sans le droit de creer" 403 \
      "$(code -d "add=1&name=x&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$P/accreditation.form.php")"
    expect "front/accreditation.form.php : soumission du dossier de A sans le droit de modifier" 403 \
      "$(code -d "submit_dossier=1&id=$(id accreditation_A)&_glpi_csrf_token=$(csrf)" "$P/accreditation.form.php")"
    expect "front/accreditation.form.php : suppression du dossier de A sans le droit" 403 \
      "$(code -d "purge=1&id=$(id accreditation_A)&_glpi_csrf_token=$(csrf)" "$P/accreditation.form.php")" ;;
  limited|general)
    expect "front/accreditation.form.php : soumission du dossier de B (autre entite)" 403 \
      "$(code -d "submit_dossier=1&id=$(id accreditation_B)&_glpi_csrf_token=$(csrf)" "$P/accreditation.form.php")"
    expect "front/accreditation.form.php : decision sur le dossier de B (autre entite)" 403 \
      "$(code -d "record_decision=1&decision=accredited&id=$(id accreditation_B)&_glpi_csrf_token=$(csrf)" "$P/accreditation.form.php")"
    expect "front/accreditation.form.php : suppression du dossier de B (autre entite)" 403 \
      "$(code -d "purge=1&id=$(id accreditation_B)&_glpi_csrf_token=$(csrf)" "$P/accreditation.form.php")" ;;
esac
