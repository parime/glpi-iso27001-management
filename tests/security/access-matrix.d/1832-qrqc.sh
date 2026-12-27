# shellcheck shell=bash
# Issue #1832 : tableau QRQC d'equipe, pages front/qrqcboard.php (liste), front/qrqcboard.form.php (reglages)
# front/qrqcboard.view.php (tableau de la semaine) et front/qrqcboard.report.php (compte rendu).
# - ISO 45001 inactive (jeu de donnees) : pages refusees a tous, super-admin compris ;
# - le super-admin active ISO 45001 : liste, fiche, tableau (avec l'evenement du registre de l'unite de
#   travail), semaine illisible ramenee a la semaine en cours, envoi sans jeton refuse ; puis trois profils
#   (comptes du fragment setup.d/1508-risques-professionnels.php) : iso-sst (entite A) voit le tableau de A
#   et pas celui de B, ne l'ecrit ni ne le supprime ; iso-sst-sans-norme et iso-sst-sans-rubrique : refus.
# Les normes du jeu de donnees (SMSI et RGPD) sont remises a la fin.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

QRQC_LIST="$BASE/plugins/grcmanager/front/qrqcboard.php"
QRQC_FORM="$BASE/plugins/grcmanager/front/qrqcboard.form.php"
QRQC_VIEW="$BASE/plugins/grcmanager/front/qrqcboard.view.php"
QRQC_REPORT="$BASE/plugins/grcmanager/front/qrqcboard.report.php"

qrqc_refused_1832() {
  expect "qrqc, $1 : liste refusee" 403 "$(code "$QRQC_LIST")"
  expect "qrqc, $1 : fiche refusee" 403 "$(code "$QRQC_FORM?id=$(id qrqc_board_A)")"
  expect "qrqc, $1 : tableau refuse" 403 "$(code "$QRQC_VIEW?id=$(id qrqc_board_A)")"
  expect "qrqc, $1 : compte rendu refuse" 403 "$(code "$QRQC_REPORT?id=$(id qrqc_board_A)")"
}

case $ROLE in
  none|reader|limited|general)
    qrqc_refused_1832 "$ROLE (ISO 45001 inactive)"
    ;;
  admin)
    qrqc_standards_1832() {
      local data="update_active_standards=1&_glpi_csrf_token=$(csrf)" s
      for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
      code -d "$data" "$P/config.php"
    }
    qrqc_refused_1832 "super-admin (ISO 45001 inactive)"

    expect "qrqc : normes actives SMSI, ISO 45001 et RGPD" 302 "$(qrqc_standards_1832 iso27001 iso45001 gdpr)"
    expect "qrqc : liste, super-admin" 200 "$(code "$QRQC_LIST")"
    contains "qrqc : boutons des tableaux, super-admin" "grc-qrqc-boards" oui "$(body "$QRQC_LIST")"
    expect "qrqc : nouvelle fiche, super-admin" 200 "$(code "$QRQC_FORM")"
    expect "qrqc : fiche de A, super-admin" 200 "$(code "$QRQC_FORM?id=$(id qrqc_board_A)")"
    expect "qrqc : tableau de A, super-admin" 200 "$(code "$QRQC_VIEW?id=$(id qrqc_board_A)")"
    expect "qrqc : tableau sans numero, renvoi a la liste" 302 "$(code "$QRQC_VIEW")"
    expect "qrqc : semaine illisible, super-admin" 200 "$(code "$QRQC_VIEW?id=$(id qrqc_board_A)&week=x")"
    view=$(body "$QRQC_VIEW?id=$(id qrqc_board_A)&week=2020-W01")
    contains "qrqc : croix de securite" "grc-qrqc-cross" oui "$view"
    contains "qrqc : evenement du registre de l'unite de travail" "Evenement SST A" oui "$view"
    contains "qrqc : pas d'evenement d'une autre entite" "Evenement SST B" non "$view"
    contains "qrqc : objectif de la semaine" "Objectif QRQC A" oui "$view"
    contains "qrqc : reunion de la semaine" "Reunion QRQC A" oui "$view"
    contains "qrqc : chronometre de la reunion" "grc-qrqc-timer" oui "$view"
    contains "qrqc : vote d'etat d'esprit ferme hors semaine en cours" "grc-qrqc-face" non "$view"
    expect "qrqc : compte rendu de A, super-admin" 200 "$(code "$QRQC_REPORT?id=$(id qrqc_board_A)&week=2020-W01")"
    report=$(body "$QRQC_REPORT?id=$(id qrqc_board_A)&week=2020-W01")
    contains "qrqc : compte rendu, reunion" "Reunion QRQC A" oui "$report"
    contains "qrqc : compte rendu, objectif" "Objectif QRQC A" oui "$report"
    contains "qrqc : compte rendu, pas de reunion de B" "Reunion QRQC B" non "$report"
    expect "qrqc : compte rendu sans numero, renvoi a la liste" 302 "$(code "$QRQC_REPORT")"
    expect "qrqc : vote sans jeton refuse" 403 \
      "$(code -d "id=$(id qrqc_board_A)&vote_mood=1&score=5" "$QRQC_VIEW")"
    contains "sante et securite : la page d'accueil mene aux tableaux QRQC" "qrqcboard.php" oui \
      "$(body "$BASE/plugins/grcmanager/front/section.php?section=hse")"
    expect "qrqc : envoi sans jeton refuse (fiche)" 403 "$(code -d "name=X&work_unit=Y&add=1" "$QRQC_FORM")"
    expect "qrqc : envoi sans jeton refuse (tableau)" 403 \
      "$(code -d "id=$(id qrqc_board_A)&add_goal=1&name=X" "$QRQC_VIEW")"
    qrqc_admin_jar=$JAR
    JAR=$(mktemp)

    expect "qrqc, profil sst : connexion" 0 "$(section_only_login iso-sst; echo $?)"
    list=$(body "$QRQC_LIST")
    contains "qrqc, profil sst : tableau de A" "Tableau QRQC A" oui "$list"
    contains "qrqc, profil sst : pas de tableau de B" "Tableau QRQC B" non "$list"
    expect "qrqc, profil sst : tableau de A" 200 "$(code "$QRQC_VIEW?id=$(id qrqc_board_A)")"
    expect "qrqc, profil sst : fiche de A" 200 "$(code "$QRQC_FORM?id=$(id qrqc_board_A)")"
    expect "qrqc, profil sst : tableau de B refuse" 403 "$(code "$QRQC_VIEW?id=$(id qrqc_board_B)")"
    expect "qrqc, profil sst : compte rendu de A" 200 "$(code "$QRQC_REPORT?id=$(id qrqc_board_A)")"
    expect "qrqc, profil sst : compte rendu de B refuse" 403 "$(code "$QRQC_REPORT?id=$(id qrqc_board_B)")"
    expect "qrqc, profil sst : cloture de reunion sur B refusee" 403 \
      "$(code -d "id=$(id qrqc_board_B)&close_meeting=1&attendees=1&_glpi_csrf_token=$(csrf)" "$QRQC_VIEW")"
    expect "qrqc, profil sst : fiche de B refusee" 403 "$(code "$QRQC_FORM?id=$(id qrqc_board_B)")"
    expect "qrqc, profil sst : ecriture sur le tableau de B refusee" 403 \
      "$(code -d "id=$(id qrqc_board_B)&week=2020-W01&add_goal=1&name=X&_glpi_csrf_token=$(csrf)" "$QRQC_VIEW")"
    expect "qrqc, profil sst : modification de B refusee" 403 \
      "$(code -d "id=$(id qrqc_board_B)&name=X&update=1&_glpi_csrf_token=$(csrf)" "$QRQC_FORM")"
    expect "qrqc, profil sst : suppression de B refusee" 403 \
      "$(code -d "id=$(id qrqc_board_B)&purge=1&_glpi_csrf_token=$(csrf)" "$QRQC_FORM")"

    expect "qrqc, sans norme : connexion" 0 "$(section_only_login iso-sst-sans-norme; echo $?)"
    qrqc_refused_1832 "sans norme"

    expect "qrqc, sans rubrique : connexion" 0 "$(section_only_login iso-sst-sans-rubrique; echo $?)"
    qrqc_refused_1832 "sans rubrique"

    rm -f "$JAR"
    JAR=$qrqc_admin_jar
    expect "qrqc : normes actives SMSI et RGPD remises" 302 "$(qrqc_standards_1832 iso27001 gdpr)"
    ;;
esac
