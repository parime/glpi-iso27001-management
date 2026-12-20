# shellcheck shell=bash
# Issue #1507 (lot 6) : satisfaction des clients (ISO 9001, 9.1.2), pages front/customerfeedback.php
# (liste et indicateurs) et front/customerfeedback.form.php (fiche).
# - ISO 9001 inactive (jeu de donnees) : liste et fiche refusees a tous, super-admin compris ;
# - le super-admin active ISO 9001 : liste, periode, fiche, enquete preremplie depuis les tickets ; puis
#   trois profils ouvrent leur session (comptes du fragment setup.d/1507-elements-non-conformes.php) :
#   iso-sortie-nc (rubrique Qualite + ISO 9001, entite A) : liste de A seulement, fiche de A, pas celle
#   de B, et pas les enquetes des tickets (sans le droit Statistiques de GLPI) ;
#   iso-sortie-nc-sans-norme et iso-sortie-nc-sans-rubrique : refus.
# Les normes du jeu de donnees (SMSI et RGPD) sont remises a la fin.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

CFB_LIST="$BASE/plugins/grcmanager/front/customerfeedback.php"
CFB_FORM="$BASE/plugins/grcmanager/front/customerfeedback.form.php"
CFB_NEW="criteria%5B0%5D%5Bfield%5D=3&criteria%5B0%5D%5Bsearchtype%5D=equals&criteria%5B0%5D%5Bvalue%5D=new"

case $ROLE in
  none|reader|limited|general)
    expect "retours clients : liste refusee (ISO 9001 inactive)" 403 "$(code "$CFB_LIST")"
    expect "retours clients : fiche refusee (ISO 9001 inactive)" 403 \
      "$(code "$CFB_FORM?id=$(id customer_feedback_A)")"
    ;;
  admin)
    cfb_standards() {
      local data="update_active_standards=1&_glpi_csrf_token=$(csrf)" s
      for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
      code -d "$data" "$P/config.php"
    }
    expect "retours clients : liste refusee au super-admin (ISO 9001 inactive)" 403 "$(code "$CFB_LIST")"

    expect "retours clients : normes actives SMSI, ISO 9001 et RGPD" 302 \
      "$(cfb_standards iso27001 iso9001 gdpr)"
    expect "retours clients : liste, super-admin" 200 "$(code "$CFB_LIST")"
    expect "retours clients : liste sur 3 mois, super-admin" 200 "$(code "$CFB_LIST?months=3")"
    expect "retours clients : periode inconnue, super-admin" 200 "$(code "$CFB_LIST?months=x")"
    expect "retours clients : liste filtree, super-admin" 200 "$(code "$CFB_LIST?$CFB_NEW")"
    contains "retours clients : enquetes des tickets de GLPI, super-admin" "grc-customer-feedback" oui \
      "$(body "$CFB_LIST")"
    expect "retours clients : nouvelle fiche, super-admin" 200 "$(code "$CFB_FORM")"
    expect "retours clients : enquete preremplie depuis les tickets, super-admin" 200 \
      "$(code "$CFB_FORM?from_tickets=12")"
    expect "retours clients : fiche de A, super-admin" 200 "$(code "$CFB_FORM?id=$(id customer_feedback_A)")"
    contains "qualite : la page d'accueil mene aux retours clients" "customerfeedback.php" oui \
      "$(body "$BASE/plugins/grcmanager/front/section.php?section=quality")"
    expect "retours clients : envoi sans jeton refuse" 403 \
      "$(code -d "name=X&add=1" "$CFB_FORM")"
    cfb_admin_jar=$JAR
    JAR=$(mktemp)

    expect "retours clients, profil qualite : connexion" 0 "$(section_only_login iso-sortie-nc; echo $?)"
    list=$(body "$CFB_LIST")
    expect "retours clients, profil qualite : liste" 200 "$(code "$CFB_LIST")"
    contains "retours clients, profil qualite : retour de A" "Retour client A" oui "$list"
    contains "retours clients, profil qualite : pas de retour de B" "Retour client B" non "$list"
    contains "retours clients, profil qualite : pas d'enquete preremplie sans Statistiques" "from_tickets=" non "$list"
    expect "retours clients, profil qualite : fiche de A" 200 "$(code "$CFB_FORM?id=$(id customer_feedback_A)")"
    expect "retours clients, profil qualite : fiche de B refusee" 403 \
      "$(code "$CFB_FORM?id=$(id customer_feedback_B)")"
    expect "retours clients, profil qualite : modification de B refusee" 403 \
      "$(code -d "id=$(id customer_feedback_B)&name=X&update=1&_glpi_csrf_token=$(csrf)" "$CFB_FORM")"
    expect "retours clients, profil qualite : suppression de B refusee" 403 \
      "$(code -d "id=$(id customer_feedback_B)&purge=1&_glpi_csrf_token=$(csrf)" "$CFB_FORM")"

    expect "retours clients, sans norme : connexion" 0 \
      "$(section_only_login iso-sortie-nc-sans-norme; echo $?)"
    expect "retours clients, sans norme : liste refusee" 403 "$(code "$CFB_LIST")"
    expect "retours clients, sans norme : fiche refusee" 403 "$(code "$CFB_FORM?id=$(id customer_feedback_A)")"

    expect "retours clients, sans rubrique : connexion" 0 \
      "$(section_only_login iso-sortie-nc-sans-rubrique; echo $?)"
    expect "retours clients, sans rubrique : liste refusee" 403 "$(code "$CFB_LIST")"
    expect "retours clients, sans rubrique : fiche refusee" 403 "$(code "$CFB_FORM?id=$(id customer_feedback_A)")"

    rm -f "$JAR"
    JAR=$cfb_admin_jar
    expect "retours clients : normes actives SMSI et RGPD remises" 302 "$(cfb_standards iso27001 gdpr)"
    ;;
esac
