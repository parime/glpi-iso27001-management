# shellcheck shell=bash
# Issue #1690 : registre de conception et developpement (ISO 9001, 8.3), pages front/designproject.php
# (liste) et front/designproject.form.php (fiche et enregistrements du dossier).
# - ISO 9001 inactive (jeu de donnees) : liste et fiche refusees a tous, super-admin compris ;
# - le super-admin active ISO 9001 : liste, fiche, onglet des enregistrements ; puis les profils du
#   fragment setup.d/1507-elements-non-conformes.php ouvrent leur session :
#   iso-sortie-nc (rubrique Qualite + ISO 9001, entite A) : liste de A seulement, fiche de A, pas celle
#   de B, aucun enregistrement ajoute ni supprime sur B ; iso-sortie-nc-sans-norme (sans l'acces a
#   ISO 9001) et iso-sortie-nc-sans-rubrique (sans la rubrique) : refus.
# Les normes du jeu de donnees (SMSI et RGPD) sont remises a la fin.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

DP_LIST="$BASE/plugins/grcmanager/front/designproject.php"
DP_FORM="$BASE/plugins/grcmanager/front/designproject.form.php"
DP_TAB="$BASE/ajax/common.tabs.php?_target=/plugins/grcmanager/front/x.php&_itemtype=GlpiPlugin%5CGrcmanager%5CDesignProject&_glpi_tab=GlpiPlugin%5CGrcmanager%5CDesignProject\$1"
DP_RUNNING="criteria%5B0%5D%5Bfield%5D=3&criteria%5B0%5D%5Bsearchtype%5D=equals&criteria%5B0%5D%5Bvalue%5D=in_progress"

case $ROLE in
  none|reader|limited|general)
    expect "conception : liste refusee (ISO 9001 inactive)" 403 "$(code "$DP_LIST")"
    expect "conception : fiche refusee (ISO 9001 inactive)" 403 "$(code "$DP_FORM?id=$(id design_A)")"
    ;;
  admin)
    dp_standards() {
      local data="update_active_standards=1&_glpi_csrf_token=$(csrf)" s
      for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
      code -d "$data" "$P/config.php"
    }
    expect "conception : liste refusee au super-admin (ISO 9001 inactive)" 403 "$(code "$DP_LIST")"

    expect "conception : normes actives SMSI, ISO 9001 et RGPD" 302 "$(dp_standards iso27001 iso9001 gdpr)"
    expect "conception : liste, super-admin" 200 "$(code "$DP_LIST")"
    expect "conception : liste filtree, super-admin" 200 "$(code "$DP_LIST?$DP_RUNNING")"
    expect "conception : nouvelle fiche, super-admin" 200 "$(code "$DP_FORM")"
    expect "conception : fiche de A, super-admin" 200 "$(code "$DP_FORM?id=$(id design_A)")"
    contains "conception : onglet des enregistrements de A" "Revue 1690-A" oui "$(body "$DP_TAB&id=$(id design_A)")"
    expect "conception : envoi sans jeton refuse" 403 "$(code -d "name=X&add=1" "$DP_FORM")"
    expect "conception : enregistrement sans jeton refuse" 403 \
      "$(code -d "id=$(id design_A)&add_record=1&kind=review" "$DP_FORM")"
    dp_admin_jar=$JAR
    JAR=$(mktemp)

    expect "conception, profil qualite : connexion" 0 "$(section_only_login iso-sortie-nc; echo $?)"
    list=$(body "$DP_LIST")
    expect "conception, profil qualite : liste" 200 "$(code "$DP_LIST")"
    contains "conception, profil qualite : dossier de A" "Conception A" oui "$list"
    contains "conception, profil qualite : pas de dossier de B" "Conception B" non "$list"
    expect "conception, profil qualite : fiche de A" 200 "$(code "$DP_FORM?id=$(id design_A)")"
    expect "conception, profil qualite : fiche de B refusee" 403 "$(code "$DP_FORM?id=$(id design_B)")"
    contains "conception, profil qualite : onglet de B vide" "Revue 1690-B" non \
      "$(body "$DP_TAB&id=$(id design_B)")"
    expect "conception, profil qualite : modification de B refusee" 403 \
      "$(code -d "id=$(id design_B)&name=X&update=1&_glpi_csrf_token=$(csrf)" "$DP_FORM")"
    expect "conception, profil qualite : enregistrement sur B refuse" 403 \
      "$(code -d "id=$(id design_B)&add_record=1&kind=review&record_date=2020-01-02&summary=X&_glpi_csrf_token=$(csrf)" "$DP_FORM")"
    expect "conception, profil qualite : suppression d'un enregistrement de B refusee" 403 \
      "$(code -d "id=$(id design_B)&delete_record=1&records_id=$(id design_record_B)&_glpi_csrf_token=$(csrf)" "$DP_FORM")"

    expect "conception, sans norme : connexion" 0 "$(section_only_login iso-sortie-nc-sans-norme; echo $?)"
    expect "conception, sans norme : liste refusee" 403 "$(code "$DP_LIST")"
    expect "conception, sans norme : fiche refusee" 403 "$(code "$DP_FORM?id=$(id design_A)")"

    expect "conception, sans rubrique : connexion" 0 "$(section_only_login iso-sortie-nc-sans-rubrique; echo $?)"
    expect "conception, sans rubrique : liste refusee" 403 "$(code "$DP_LIST")"
    expect "conception, sans rubrique : fiche refusee" 403 "$(code "$DP_FORM?id=$(id design_A)")"

    rm -f "$JAR"
    JAR=$dp_admin_jar
    expect "conception : normes actives SMSI et RGPD remises" 302 "$(dp_standards iso27001 gdpr)"
    ;;
esac
