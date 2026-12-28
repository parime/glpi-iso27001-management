# shellcheck shell=bash
# Issue #1903 : analyses de risque ciblees de PCI DSS (sous-page de Reglementations). Lecture avec le
# droit de la rubrique, dans les entites de la session ; ecriture avec le droit de creer ou modifier,
# jeton CSRF verifie par GLPI ; approbation par l'approbateur designe seulement ; titre du risque lie
# masque sans le droit sur les risques.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/pcitra.php
see_pci=oui; [ "$ROLE" = none ] && see_pci=non
# Le profil general n'a pas le droit sur les risques.
see_pci_risk=non; case $ROLE in reader|limited|admin) see_pci_risk=oui ;; esac
pci_list=$(curl -s -c "$JAR" -b "$JAR" "$P/pcitra.php")
contains "analyses PCI DSS : analyse de A" "Analyse PCI fictive securite A" $see_pci "$pci_list"
contains "analyses PCI DSS : analyse de B" "Analyse PCI fictive securite B" $SEE_B "$pci_list"
pci_form=$(tab 'GlpiPlugin%5CGrcmanager%5CPciTra' 'GlpiPlugin%5CGrcmanager%5CPciTra$main' "$(id pcitra_A)")
contains "fiche de l'analyse de A : contenu" "Analyse PCI fictive securite A" $see_pci "$pci_form"
contains "fiche de l'analyse de A : titre du risque lie" "Risque securite" $see_pci_risk "$pci_form"
case $ROLE in
  none)
    expect "front/pcitra.form.php : fiche de l'analyse de A : sans droit" 403 "$(code "$P/pcitra.form.php?id=$(id pcitra_A)")"
    expect "front/pcitra.pdf.php : PDF : sans droit" 403 "$(code "$P/pcitra.pdf.php")" ;;
  reader|limited|general)
    expect "front/pcitra.form.php : fiche de l'analyse de A" 200 "$(code "$P/pcitra.form.php?id=$(id pcitra_A)")"
    expect "front/pcitra.form.php : fiche de l'analyse de B (autre entite)" 403 "$(code "$P/pcitra.form.php?id=$(id pcitra_B)")"
    expect "front/pcitra.pdf.php : PDF de l'analyse de A" 200 "$(code "$P/pcitra.pdf.php?id=$(id pcitra_A)")"
    expect "front/pcitra.pdf.php : PDF de l'analyse de B (autre entite)" 403 "$(code "$P/pcitra.pdf.php?id=$(id pcitra_B)")"
    expect "front/pcitra.form.php : approuver sans etre l'approbateur" 403 \
      "$(code -d "approve=1&id=$(id pcitra_A)&content_hash=x&_glpi_csrf_token=$(csrf)" "$P/pcitra.form.php")" ;;
  admin)
    expect "front/pcitra.form.php : fiche de l'analyse de B : super-admin" 200 "$(code "$P/pcitra.form.php?id=$(id pcitra_B)")"
    expect "front/pcitra.pdf.php : PDF de toutes les analyses" 200 "$(code "$P/pcitra.pdf.php")" ;;
esac
expect "front/pcitra.form.php : ajout sans jeton CSRF" 403 \
  "$(code -d "add=1&name=x&requirement=11.6.1&entities_id=$(id a)" "$P/pcitra.form.php")"
expect "front/pcitra.form.php : approbation sans jeton CSRF" 403 \
  "$(code -d "approve=1&id=$(id pcitra_A)&content_hash=x" "$P/pcitra.form.php")"
case $ROLE in
  none|reader)
    expect "front/pcitra.form.php : ajout sans le droit de creer" 403 \
      "$(code -d "add=1&name=x&requirement=11.6.1&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$P/pcitra.form.php")"
    expect "front/pcitra.form.php : modification de l'analyse de A sans le droit" 403 \
      "$(code -d "update=1&id=$(id pcitra_A)&decision=x&_glpi_csrf_token=$(csrf)" "$P/pcitra.form.php")"
    expect "front/pcitra.form.php : suppression de l'analyse de A sans le droit" 403 \
      "$(code -d "purge=1&id=$(id pcitra_A)&_glpi_csrf_token=$(csrf)" "$P/pcitra.form.php")" ;;
  limited|general)
    expect "front/pcitra.form.php : modification de l'analyse de B (autre entite)" 403 \
      "$(code -d "update=1&id=$(id pcitra_B)&decision=x&_glpi_csrf_token=$(csrf)" "$P/pcitra.form.php")"
    expect "front/pcitra.form.php : suppression de l'analyse de B (autre entite)" 403 \
      "$(code -d "purge=1&id=$(id pcitra_B)&_glpi_csrf_token=$(csrf)" "$P/pcitra.form.php")" ;;
esac
