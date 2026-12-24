# shellcheck shell=bash
# Issue #1508 (lot 2) : accidents du travail, incidents et presque-accidents (ISO 45001, 10.2), pages
# front/workincident.php (liste, indicateurs et taux) et front/workincident.form.php (fiche).
# - ISO 45001 inactive (jeu de donnees) : liste et fiche refusees a tous, super-admin compris ;
# - le super-admin active ISO 45001 : liste, periode et heures travaillees, fiche, accueil de la rubrique ;
#   puis trois profils ouvrent leur session (comptes du fragment setup.d/1508-risques-professionnels.php) :
#   iso-sst (entite A) : liste de A seulement, fiche de A, pas celle de B ; iso-sst-sans-norme et
#   iso-sst-sans-rubrique : refus.
# Les normes du jeu de donnees (SMSI et RGPD) sont remises a la fin.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

WIN_LIST="$BASE/plugins/grcmanager/front/workincident.php"
WIN_FORM="$BASE/plugins/grcmanager/front/workincident.form.php"

case $ROLE in
  none|reader|limited|general)
    expect "accidents et incidents : liste refusee (ISO 45001 inactive)" 403 "$(code "$WIN_LIST")"
    expect "accidents et incidents : fiche refusee (ISO 45001 inactive)" 403 \
      "$(code "$WIN_FORM?id=$(id work_incident_A)")"
    ;;
  admin)
    win_standards() {
      local data="update_active_standards=1&_glpi_csrf_token=$(csrf)" s
      for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
      code -d "$data" "$P/config.php"
    }
    expect "accidents et incidents : liste refusee au super-admin (ISO 45001 inactive)" 403 "$(code "$WIN_LIST")"

    expect "accidents et incidents : normes actives SMSI, ISO 45001 et RGPD" 302 \
      "$(win_standards iso27001 iso45001 gdpr)"
    expect "accidents et incidents : liste, super-admin" 200 "$(code "$WIN_LIST")"
    expect "accidents et incidents : periode et heures, super-admin" 200 "$(code "$WIN_LIST?months=3&hours=80000")"
    expect "accidents et incidents : valeurs inconnues, super-admin" 200 "$(code "$WIN_LIST?months=x&hours=y")"
    contains "accidents et incidents : indicateurs, super-admin" "grc-work-incidents" oui "$(body "$WIN_LIST")"
    expect "accidents et incidents : nouvelle fiche, super-admin" 200 "$(code "$WIN_FORM")"
    expect "accidents et incidents : fiche de A, super-admin" 200 "$(code "$WIN_FORM?id=$(id work_incident_A)")"
    contains "sante et securite : la page d'accueil mene aux accidents" "workincident.php" oui \
      "$(body "$BASE/plugins/grcmanager/front/section.php?section=hse")"
    expect "accidents et incidents : envoi sans jeton refuse" 403 "$(code -d "name=X&add=1" "$WIN_FORM")"
    win_admin_jar=$JAR
    JAR=$(mktemp)

    expect "accidents et incidents, profil sst : connexion" 0 "$(section_only_login iso-sst; echo $?)"
    list=$(body "$WIN_LIST")
    expect "accidents et incidents, profil sst : liste" 200 "$(code "$WIN_LIST")"
    contains "accidents et incidents, profil sst : evenement de A" "Evenement SST A" oui "$list"
    contains "accidents et incidents, profil sst : pas d'evenement de B" "Evenement SST B" non "$list"
    expect "accidents et incidents, profil sst : fiche de A" 200 "$(code "$WIN_FORM?id=$(id work_incident_A)")"
    expect "accidents et incidents, profil sst : fiche de B refusee" 403 \
      "$(code "$WIN_FORM?id=$(id work_incident_B)")"
    expect "accidents et incidents, profil sst : modification de B refusee" 403 \
      "$(code -d "id=$(id work_incident_B)&name=X&update=1&_glpi_csrf_token=$(csrf)" "$WIN_FORM")"
    expect "accidents et incidents, profil sst : suppression de B refusee" 403 \
      "$(code -d "id=$(id work_incident_B)&purge=1&_glpi_csrf_token=$(csrf)" "$WIN_FORM")"

    expect "accidents et incidents, sans norme : connexion" 0 \
      "$(section_only_login iso-sst-sans-norme; echo $?)"
    expect "accidents et incidents, sans norme : liste refusee" 403 "$(code "$WIN_LIST")"
    expect "accidents et incidents, sans norme : fiche refusee" 403 \
      "$(code "$WIN_FORM?id=$(id work_incident_A)")"

    expect "accidents et incidents, sans rubrique : connexion" 0 \
      "$(section_only_login iso-sst-sans-rubrique; echo $?)"
    expect "accidents et incidents, sans rubrique : liste refusee" 403 "$(code "$WIN_LIST")"
    expect "accidents et incidents, sans rubrique : fiche refusee" 403 \
      "$(code "$WIN_FORM?id=$(id work_incident_A)")"

    rm -f "$JAR"
    JAR=$win_admin_jar
    expect "accidents et incidents : normes actives SMSI et RGPD remises" 302 "$(win_standards iso27001 gdpr)"
    ;;
esac
