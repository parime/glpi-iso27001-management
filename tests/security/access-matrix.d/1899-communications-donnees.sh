# shellcheck shell=bash
# Issue #1899 : registre des communications de donnees a des tiers et aux autorites (liste, fiche
# front/datadisclosure.form.php, export front/datadisclosure.export.php, onglet du ticket, reglage
# de la conservation). Droit « Protection des donnees personnelles » et entite de la
# fiche : sans ce droit, ni titre, ni nombre, ni destinataire.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
readable front/datadisclosure.php
DDF="$P/datadisclosure.form.php"
DDE="$P/datadisclosure.export.php"
DDT='GlpiPlugin%5CGrcmanager%5CDataDisclosure$1'
case $ROLE in
  none|general) DD_SEE=non; DD_READ=403; DD_A=403; DD_B=403 ;;
  reader)       DD_SEE=oui; DD_READ=200; DD_A=403; DD_B=403 ;;
  limited)      DD_SEE=oui; DD_READ=200; DD_A=302; DD_B=403 ;;
  *)            DD_SEE=oui; DD_READ=200; DD_A=302; DD_B=302 ;;
esac
dd_list=$(curl -s -c "$JAR" -b "$JAR" "$P/datadisclosure.php")
contains "communications de donnees : celle de A" "Communication securite A" $DD_SEE "$dd_list"
contains "communications de donnees : celle de B" "Communication securite B" "$SEE_B" "$dd_list"
expect "front/datadisclosure.form.php : fiche de A" $DD_READ "$(code "$DDF?id=$(id disclosure_A)")"
expect "front/datadisclosure.form.php : fiche de B" "$([ "$ROLE" = admin ] && echo 200 || echo 403)" \
  "$(code "$DDF?id=$(id disclosure_B)")"
expect "front/datadisclosure.export.php : PDF" $DD_READ "$(code "$DDE?format=pdf")"
dd_csv=$(curl -s -c "$JAR" -b "$JAR" "$DDE?format=csv")
contains "front/datadisclosure.export.php : CSV, communication de A" "Autorite fictive A" $DD_SEE "$dd_csv"
contains "front/datadisclosure.export.php : CSV, communication de B" "Autorite fictive B" "$SEE_B" "$dd_csv"
expect "front/datadisclosure.form.php : modifier la fiche de A" $DD_A \
  "$(code -d "update=1&id=$(id disclosure_A)&comment=securite&_glpi_csrf_token=$(csrf)" "$DDF")"
expect "front/datadisclosure.form.php : modifier la fiche de B" $DD_B \
  "$(code -d "update=1&id=$(id disclosure_B)&comment=securite&_glpi_csrf_token=$(csrf)" "$DDF")"
expect "front/datadisclosure.form.php : modifier sans jeton CSRF" 403 \
  "$(code -d "update=1&id=$(id disclosure_A)&comment=securite" "$DDF")"
if [ "$ROLE" != admin ]; then
  expect "front/datadisclosure.form.php : supprimer la fiche de B" 403 \
    "$(code -d "purge=1&id=$(id disclosure_B)&_glpi_csrf_token=$(csrf)" "$DDF")"
fi
dd_tab=$(tab Ticket "$DDT" "$(id disclosure_ticket)")
case $ROLE in
  none|general)
    contains "onglet Communications d'un ticket : rien sans le droit" "Communication securite A" non "$dd_tab"
    contains "onglet Communications d'un ticket : pas de bouton sans le droit" "datadisclosure.form.php" non "$dd_tab"
    expect "front/datadisclosure.form.php : inscrire une communication sans le droit" 403 \
      "$(code -d "add=1&recipient_name=x&_glpi_csrf_token=$(csrf)" "$DDF")"
    expect "conservation des communications : reglage sans le droit" 403 \
      "$(code -d "update_data_disclosure_retention=1&data_disclosure_retention_years=1&_glpi_csrf_token=$(csrf)" "$P/config.php")" ;;
  reader)
    expect "front/datadisclosure.form.php : inscrire une communication en lecture seule" 403 \
      "$(code -d "add=1&recipient_name=x&_glpi_csrf_token=$(csrf)" "$DDF")" ;;
  admin)
    contains "onglet Communications d'un ticket : communication de A" "Communication securite A" oui "$dd_tab" ;;
esac
contains "communications de donnees : aucune fiche signalee sans duree de conservation reglee" "grc-data-disclosure-expired" non "$dd_list"
