# shellcheck shell=bash
# Issue #1691 : biens confies par les clients ou les prestataires externes (ISO 9001, 8.5.3), pages
# front/entrustedproperty.php (liste) et front/entrustedproperty.form.php (fiche et evenements du bien).
# - ISO 9001 inactive (jeu de donnees) : liste et fiche refusees a tous, super-admin compris ;
# - le super-admin active ISO 9001 : liste, fiche, onglet des evenements ; puis les profils du fragment
#   setup.d/1507-elements-non-conformes.php ouvrent leur session :
#   iso-sortie-nc (rubrique Qualite + ISO 9001, entite A) : liste de A seulement, fiche de A, pas celle
#   de B, aucun evenement ajoute, supprime ni complete sur B ; iso-sortie-nc-sans-norme (sans l'acces a
#   ISO 9001) et iso-sortie-nc-sans-rubrique (sans la rubrique) : refus.
# Les normes du jeu de donnees (SMSI et RGPD) sont remises a la fin.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

EP_LIST="$BASE/plugins/grcmanager/front/entrustedproperty.php"
EP_FORM="$BASE/plugins/grcmanager/front/entrustedproperty.form.php"
EP_TAB="$BASE/ajax/common.tabs.php?_target=/plugins/grcmanager/front/x.php&_itemtype=GlpiPlugin%5CGrcmanager%5CEntrustedProperty&_glpi_tab=GlpiPlugin%5CGrcmanager%5CEntrustedProperty\$1"
EP_HELD="criteria%5B0%5D%5Bfield%5D=3&criteria%5B0%5D%5Bsearchtype%5D=equals&criteria%5B0%5D%5Bvalue%5D=held"

case $ROLE in
  none|reader|limited|general)
    expect "biens confies : liste refusee (ISO 9001 inactive)" 403 "$(code "$EP_LIST")"
    expect "biens confies : fiche refusee (ISO 9001 inactive)" 403 "$(code "$EP_FORM?id=$(id entrusted_A)")"
    ;;
  admin)
    ep_standards() {
      local data="update_active_standards=1&_glpi_csrf_token=$(csrf)" s
      for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
      code -d "$data" "$P/config.php"
    }
    expect "biens confies : liste refusee au super-admin (ISO 9001 inactive)" 403 "$(code "$EP_LIST")"

    expect "biens confies : normes actives SMSI, ISO 9001 et RGPD" 302 "$(ep_standards iso27001 iso9001 gdpr)"
    expect "biens confies : liste, super-admin" 200 "$(code "$EP_LIST")"
    expect "biens confies : liste filtree, super-admin" 200 "$(code "$EP_LIST?$EP_HELD")"
    expect "biens confies : nouvelle fiche, super-admin" 200 "$(code "$EP_FORM")"
    expect "biens confies : fiche de A, super-admin" 200 "$(code "$EP_FORM?id=$(id entrusted_A)")"
    contains "biens confies : onglet des evenements de A" "Dommage 1691-A" oui "$(body "$EP_TAB&id=$(id entrusted_A)")"
    expect "biens confies : envoi sans jeton refuse" 403 "$(code -d "name=X&owner_name=Y&add=1" "$EP_FORM")"
    expect "biens confies : evenement sans jeton refuse" 403 \
      "$(code -d "id=$(id entrusted_A)&add_record=1&kind=damage" "$EP_FORM")"
    ep_admin_jar=$JAR
    JAR=$(mktemp)

    expect "biens confies, profil qualite : connexion" 0 "$(section_only_login iso-sortie-nc; echo $?)"
    list=$(body "$EP_LIST")
    expect "biens confies, profil qualite : liste" 200 "$(code "$EP_LIST")"
    contains "biens confies, profil qualite : bien de A" "Bien confie A" oui "$list"
    contains "biens confies, profil qualite : pas de bien de B" "Bien confie B" non "$list"
    expect "biens confies, profil qualite : fiche de A" 200 "$(code "$EP_FORM?id=$(id entrusted_A)")"
    expect "biens confies, profil qualite : fiche de B refusee" 403 "$(code "$EP_FORM?id=$(id entrusted_B)")"
    contains "biens confies, profil qualite : onglet de B vide" "Dommage 1691-B" non \
      "$(body "$EP_TAB&id=$(id entrusted_B)")"
    expect "biens confies, profil qualite : modification de B refusee" 403 \
      "$(code -d "id=$(id entrusted_B)&name=X&update=1&_glpi_csrf_token=$(csrf)" "$EP_FORM")"
    expect "biens confies, profil qualite : evenement sur B refuse" 403 \
      "$(code -d "id=$(id entrusted_B)&add_record=1&kind=loss&event_date=2020-01-03&description=X&_glpi_csrf_token=$(csrf)" "$EP_FORM")"
    expect "biens confies, profil qualite : proprietaire de B prevenu refuse" 403 \
      "$(code -d "id=$(id entrusted_B)&inform_owner=1&records_id=$(id entrusted_event_B)&owner_informed_date=2020-01-03&_glpi_csrf_token=$(csrf)" "$EP_FORM")"
    expect "biens confies, profil qualite : suppression d'un evenement de B refusee" 403 \
      "$(code -d "id=$(id entrusted_B)&delete_record=1&records_id=$(id entrusted_event_B)&_glpi_csrf_token=$(csrf)" "$EP_FORM")"

    expect "biens confies, sans norme : connexion" 0 "$(section_only_login iso-sortie-nc-sans-norme; echo $?)"
    expect "biens confies, sans norme : liste refusee" 403 "$(code "$EP_LIST")"
    expect "biens confies, sans norme : fiche refusee" 403 "$(code "$EP_FORM?id=$(id entrusted_A)")"

    expect "biens confies, sans rubrique : connexion" 0 "$(section_only_login iso-sortie-nc-sans-rubrique; echo $?)"
    expect "biens confies, sans rubrique : liste refusee" 403 "$(code "$EP_LIST")"
    expect "biens confies, sans rubrique : fiche refusee" 403 "$(code "$EP_FORM?id=$(id entrusted_A)")"

    rm -f "$JAR"
    JAR=$ep_admin_jar
    expect "biens confies : normes actives SMSI et RGPD remises" 302 "$(ep_standards iso27001 gdpr)"
    ;;
esac
