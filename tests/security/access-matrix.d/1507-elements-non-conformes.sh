# shellcheck shell=bash
# Issue #1507 (lot 5) : elements de sortie non conformes (ISO 9001, 8.7), pages
# front/nonconformingoutput.php (liste) et front/nonconformingoutput.form.php (fiche), et page d'accueil de
# la rubrique « Qualite (ISO 9001) » (front/section.php?section=quality).
# - ISO 9001 inactive (jeu de donnees) : liste et fiche refusees a tous, super-admin compris ;
# - le super-admin active ISO 9001 : liste, fiche, page d'accueil de la rubrique ; puis trois profils
#   ouvrent leur session (fragment setup.d/1507-elements-non-conformes.php) :
#   iso-sortie-nc (rubrique Qualite + ISO 9001, entite A) : liste de A seulement, fiche de A, pas celle
#   de B ; iso-sortie-nc-sans-norme (sans l'acces a ISO 9001) et iso-sortie-nc-sans-rubrique (sans la
#   rubrique) : refus.
# Les normes du jeu de donnees (SMSI et RGPD) sont remises a la fin.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

NCO_LIST="$BASE/plugins/grcmanager/front/nonconformingoutput.php"
NCO_FORM="$BASE/plugins/grcmanager/front/nonconformingoutput.form.php"
NCO_HUB="$BASE/plugins/grcmanager/front/section.php?section=quality"
NCO_OPEN="criteria%5B0%5D%5Bfield%5D=3&criteria%5B0%5D%5Bsearchtype%5D=equals&criteria%5B0%5D%5Bvalue%5D=open"

case $ROLE in
  none|reader|limited|general)
    expect "sorties non conformes : liste refusee (ISO 9001 inactive)" 403 "$(code "$NCO_LIST")"
    expect "sorties non conformes : fiche refusee (ISO 9001 inactive)" 403 \
      "$(code "$NCO_FORM?id=$(id nc_output_A)")"
    ;;
  admin)
    nco_standards() {
      local data="update_active_standards=1&_glpi_csrf_token=$(csrf)" s
      for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
      code -d "$data" "$P/config.php"
    }
    expect "sorties non conformes : liste refusee au super-admin (ISO 9001 inactive)" 403 "$(code "$NCO_LIST")"

    expect "sorties non conformes : normes actives SMSI, ISO 9001 et RGPD" 302 \
      "$(nco_standards iso27001 iso9001 gdpr)"
    expect "sorties non conformes : liste, super-admin" 200 "$(code "$NCO_LIST")"
    expect "sorties non conformes : liste filtree, super-admin" 200 \
      "$(code "$NCO_LIST?$NCO_OPEN")"
    expect "sorties non conformes : nouvelle fiche, super-admin" 200 "$(code "$NCO_FORM")"
    expect "sorties non conformes : fiche de A, super-admin" 200 "$(code "$NCO_FORM?id=$(id nc_output_A)")"
    expect "qualite : page d'accueil de la rubrique, super-admin" 200 "$(code "$NCO_HUB")"
    contains "qualite : la page d'accueil mene aux sorties non conformes" "nonconformingoutput.php" oui \
      "$(body "$NCO_HUB")"
    expect "sorties non conformes : envoi sans jeton refuse" 403 \
      "$(code -d "name=X&add=1" "$NCO_FORM")"
    nco_admin_jar=$JAR
    JAR=$(mktemp)

    expect "sorties non conformes, profil qualite : connexion" 0 "$(section_only_login iso-sortie-nc; echo $?)"
    list=$(body "$NCO_LIST")
    expect "sorties non conformes, profil qualite : liste" 200 "$(code "$NCO_LIST")"
    contains "sorties non conformes, profil qualite : element de A" "Sortie non conforme A" oui "$list"
    contains "sorties non conformes, profil qualite : pas d'element de B" "Sortie non conforme B" non "$list"
    expect "sorties non conformes, profil qualite : fiche de A" 200 "$(code "$NCO_FORM?id=$(id nc_output_A)")"
    expect "sorties non conformes, profil qualite : fiche de B refusee" 403 \
      "$(code "$NCO_FORM?id=$(id nc_output_B)")"
    expect "sorties non conformes, profil qualite : modification de B refusee" 403 \
      "$(code -d "id=$(id nc_output_B)&name=X&update=1&_glpi_csrf_token=$(csrf)" "$NCO_FORM")"

    expect "sorties non conformes, sans norme : connexion" 0 \
      "$(section_only_login iso-sortie-nc-sans-norme; echo $?)"
    expect "sorties non conformes, sans norme : liste refusee" 403 "$(code "$NCO_LIST")"
    expect "sorties non conformes, sans norme : fiche refusee" 403 "$(code "$NCO_FORM?id=$(id nc_output_A)")"

    expect "sorties non conformes, sans rubrique : connexion" 0 \
      "$(section_only_login iso-sortie-nc-sans-rubrique; echo $?)"
    expect "sorties non conformes, sans rubrique : liste refusee" 403 "$(code "$NCO_LIST")"
    expect "sorties non conformes, sans rubrique : fiche refusee" 403 "$(code "$NCO_FORM?id=$(id nc_output_A)")"

    rm -f "$JAR"
    JAR=$nco_admin_jar
    expect "sorties non conformes : normes actives SMSI et RGPD remises" 302 "$(nco_standards iso27001 gdpr)"
    ;;
esac
