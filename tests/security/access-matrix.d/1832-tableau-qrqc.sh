# shellcheck shell=bash
# Issue #1832 : tableau QRQC d'equipe, pages front/qrqcboard.php (liste), front/qrqcboard.form.php (fiche du
# tableau) et front/qrqcboard.board.php (tableau et ses envois).
# - ISO 45001 inactive (jeu de donnees) : pages refusees a tous, super-admin compris ;
# - le super-admin active ISO 45001 : pages ouvertes, envoi sans jeton refuse, action d'une autre equipe
#   refusee ; puis les profils ouvrent leur session :
#   iso-sst (entite A, rubrique complete, sans les non-conformites) : tableau de A seulement, jour sur et
#   presque-accident sur A, rien sur B ; actions de A invisibles, ni creation ni avancement ;
#   iso-sst-lecteur (lecture seule) : tableau de A, aucun envoi ; iso-sst-sans-norme, iso-sst-sans-rubrique :
#   refus.
# Les normes du jeu de donnees (SMSI et RGPD) sont remises a la fin.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

QB_LIST="$BASE/plugins/grcmanager/front/qrqcboard.php"
QB_FORM="$BASE/plugins/grcmanager/front/qrqcboard.form.php"
QB_BOARD="$BASE/plugins/grcmanager/front/qrqcboard.board.php"
QB_DAY=$(date +%Y-%m-%d)

case $ROLE in
  none|reader|limited|general)
    expect "tableau QRQC : liste refusee (ISO 45001 inactive)" 403 "$(code "$QB_LIST")"
    expect "tableau QRQC : tableau refuse (ISO 45001 inactive)" 403 "$(code "$QB_BOARD?id=$(id qrqc_board_A)")"
    ;;
  admin)
    qb_standards() {
      local data="update_active_standards=1&_glpi_csrf_token=$(csrf)" s
      for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
      code -d "$data" "$P/config.php"
    }
    expect "tableau QRQC : tableau refuse au super-admin (ISO 45001 inactive)" 403 \
      "$(code "$QB_BOARD?id=$(id qrqc_board_A)")"
    expect "tableau QRQC : normes actives SMSI, ISO 45001 et RGPD" 302 "$(qb_standards iso27001 iso45001 gdpr)"
    expect "tableau QRQC : liste, super-admin" 200 "$(code "$QB_LIST")"
    expect "tableau QRQC : fiche de A, super-admin" 200 "$(code "$QB_FORM?id=$(id qrqc_board_A)")"
    expect "tableau QRQC : tableau de A, super-admin" 200 "$(code "$QB_BOARD?id=$(id qrqc_board_A)")"
    expect "tableau QRQC : semaine illisible, super-admin" 200 "$(code "$QB_BOARD?id=$(id qrqc_board_A)&week=x")"
    contains "tableau QRQC : action suivie par A" "Constat securite A" oui "$(body "$QB_BOARD?id=$(id qrqc_board_A)")"
    contains "sante et securite : la page d'accueil mene au tableau QRQC" "qrqcboard.php" oui \
      "$(body "$BASE/plugins/grcmanager/front/section.php?section=hse")"
    expect "tableau QRQC : envoi sans jeton refuse" 403 \
      "$(code -d "safe_day=$QB_DAY" "$QB_BOARD?id=$(id qrqc_board_A)")"
    expect "tableau QRQC : action de B depuis le tableau de A refusee" 403 \
      "$(code -d "action_status=in_progress&nonconformities_id=$(id nc_B)&_glpi_csrf_token=$(csrf)" \
        "$QB_BOARD?id=$(id qrqc_board_A)")"
    expect "tableau QRQC : envoi inconnu refuse" 403 \
      "$(code -d "bogus=1&_glpi_csrf_token=$(csrf)" "$QB_BOARD?id=$(id qrqc_board_A)")"
    expect "tableau QRQC : tableau inexistant refuse" 404 "$(code "$QB_BOARD?id=999999999")"
    qb_admin_jar=$JAR
    JAR=$(mktemp)

    expect "tableau QRQC, profil sst : connexion" 0 "$(section_only_login iso-sst; echo $?)"
    list=$(body "$QB_LIST")
    contains "tableau QRQC, profil sst : tableau de A" "Tableau QRQC A" oui "$list"
    contains "tableau QRQC, profil sst : pas de tableau de B" "Tableau QRQC B" non "$list"
    board=$(body "$QB_BOARD?id=$(id qrqc_board_A)")
    contains "tableau QRQC, profil sst : croix de A" "grc-qrqc-zone-safety" oui "$board"
    contains "tableau QRQC, profil sst : actions de A invisibles sans les non-conformites" \
      "Constat securite A" non "$board"
    expect "tableau QRQC, profil sst : tableau de B refuse" 403 "$(code "$QB_BOARD?id=$(id qrqc_board_B)")"
    expect "tableau QRQC, profil sst : fiche de B refusee" 403 "$(code "$QB_FORM?id=$(id qrqc_board_B)")"
    expect "tableau QRQC, profil sst : jour sur sur A" 302 \
      "$(code -d "safe_day=$QB_DAY&_glpi_csrf_token=$(csrf)" "$QB_BOARD?id=$(id qrqc_board_A)")"
    expect "tableau QRQC, profil sst : jour sur sur B refuse" 403 \
      "$(code -d "safe_day=$QB_DAY&_glpi_csrf_token=$(csrf)" "$QB_BOARD?id=$(id qrqc_board_B)")"
    expect "tableau QRQC, profil sst : presque-accident sur A" 302 \
      "$(code -d "event=near_miss&event_day=$QB_DAY&_glpi_csrf_token=$(csrf)" "$QB_BOARD?id=$(id qrqc_board_A)")"
    expect "tableau QRQC, profil sst : accident sur B refuse" 403 \
      "$(code -d "event=accident&_glpi_csrf_token=$(csrf)" "$QB_BOARD?id=$(id qrqc_board_B)")"
    expect "tableau QRQC, profil sst : action sans les non-conformites refusee" 403 \
      "$(code -d "add_action=1&problem=P&corrective_action=A&_glpi_csrf_token=$(csrf)" \
        "$QB_BOARD?id=$(id qrqc_board_A)")"
    expect "tableau QRQC, profil sst : avancement sans les non-conformites refuse" 403 \
      "$(code -d "action_status=in_progress&nonconformities_id=$(id nc_A)&_glpi_csrf_token=$(csrf)" \
        "$QB_BOARD?id=$(id qrqc_board_A)")"
    expect "tableau QRQC, profil sst : modification du tableau de B refusee" 403 \
      "$(code -d "id=$(id qrqc_board_B)&name=X&update=1&_glpi_csrf_token=$(csrf)" "$QB_FORM")"

    expect "tableau QRQC, lecture seule : connexion" 0 "$(section_only_login iso-sst-lecteur; echo $?)"
    expect "tableau QRQC, lecture seule : tableau de A" 200 "$(code "$QB_BOARD?id=$(id qrqc_board_A)")"
    expect "tableau QRQC, lecture seule : jour sur refuse" 403 \
      "$(code -d "safe_day=$QB_DAY&_glpi_csrf_token=$(csrf)" "$QB_BOARD?id=$(id qrqc_board_A)")"
    expect "tableau QRQC, lecture seule : accident refuse" 403 \
      "$(code -d "event=accident&_glpi_csrf_token=$(csrf)" "$QB_BOARD?id=$(id qrqc_board_A)")"
    expect "tableau QRQC, lecture seule : creation d'un tableau refusee" 403 \
      "$(code -d "name=X&add=1&_glpi_csrf_token=$(csrf)" "$QB_FORM")"

    expect "tableau QRQC, sans norme : connexion" 0 "$(section_only_login iso-sst-sans-norme; echo $?)"
    expect "tableau QRQC, sans norme : tableau refuse" 403 "$(code "$QB_BOARD?id=$(id qrqc_board_A)")"
    expect "tableau QRQC, sans rubrique : connexion" 0 "$(section_only_login iso-sst-sans-rubrique; echo $?)"
    expect "tableau QRQC, sans rubrique : liste refusee" 403 "$(code "$QB_LIST")"
    expect "tableau QRQC, sans rubrique : tableau refuse" 403 "$(code "$QB_BOARD?id=$(id qrqc_board_A)")"

    rm -f "$JAR"
    JAR=$qb_admin_jar
    expect "tableau QRQC : normes actives SMSI et RGPD remises" 302 "$(qb_standards iso27001 gdpr)"
    ;;
esac
