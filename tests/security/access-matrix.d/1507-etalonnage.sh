# shellcheck shell=bash
# Issue #1507 (lot 4) : equipements de mesure (ISO 9001, 7.1.5), pages front/calibrationplan.php
# (liste a echeance) et front/calibrationplan.form.php (saisie de l'onglet « Etalonnage »).
# - ISO 9001 inactive (jeu de donnees) : la liste est refusee a tous, super-admin compris, et l'onglet
#   n'apparait pas ;
# - le super-admin active ISO 9001 : la liste et l'onglet s'ouvrent ; puis trois profils ouvrent leur
#   session (fragment setup.d/1507-etalonnage.php) :
#   iso-etalonnage (rubrique Qualite + ISO 9001, entite A) : liste de A seulement, onglet, saisie ;
#   iso-etalonnage-sans-norme (sans l'acces a ISO 9001) et iso-etalonnage-sans-rubrique (sans la
#   rubrique) : refus.
# Les normes du jeu de donnees (SMSI et RGPD) sont remises a la fin.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

CALIBRATION_LIST="$BASE/plugins/grcmanager/front/calibrationplan.php"
CALIBRATION_FORM="$BASE/plugins/grcmanager/front/calibrationplan.form.php"
CALIBRATION_TAB='GlpiPlugin%5CGrcmanager%5CCalibrationPlan$1'

case $ROLE in
  none|reader|limited|general)
    expect "etalonnage : liste refusee (ISO 9001 inactive)" 403 "$(code "$CALIBRATION_LIST")"
    ;;
  admin)
    calibration_standards() {
      local data="update_active_standards=1&_glpi_csrf_token=$(csrf)" s
      for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
      code -d "$data" "$P/config.php"
    }
    expect "etalonnage : liste refusee au super-admin (ISO 9001 inactive)" 403 "$(code "$CALIBRATION_LIST")"
    contains "etalonnage : pas d'onglet (ISO 9001 inactive)" "grc-calibration-tab" non \
      "$(tab Computer "$CALIBRATION_TAB" "$(id computer_A)")"

    expect "etalonnage : normes actives SMSI, ISO 9001 et RGPD" 302 "$(calibration_standards iso27001 iso9001 gdpr)"
    expect "etalonnage : liste, super-admin" 200 "$(code "$CALIBRATION_LIST")"
    expect "etalonnage : liste filtree, super-admin" 200 "$(code "$CALIBRATION_LIST?status=overdue")"
    contains "etalonnage : onglet, super-admin" "grc-calibration-tab" oui \
      "$(tab Computer "$CALIBRATION_TAB" "$(id computer_A)")"
    expect "etalonnage : envoi sans jeton refuse" 403 \
      "$(code -d "itemtype=Computer&items_id=$(id computer_A)&save_plan=1" "$CALIBRATION_FORM")"
    calibration_admin_jar=$JAR
    JAR=$(mktemp)

    expect "etalonnage, profil qualite : connexion" 0 "$(section_only_login iso-etalonnage; echo $?)"
    list=$(body "$CALIBRATION_LIST")
    expect "etalonnage, profil qualite : liste" 200 "$(code "$CALIBRATION_LIST")"
    contains "etalonnage, profil qualite : equipement de A" "PC securite A" oui "$list"
    contains "etalonnage, profil qualite : pas d'equipement de B" "PC securite B" non "$list"
    contains "etalonnage, profil qualite : onglet de A" "grc-calibration-tab" oui \
      "$(tab Computer "$CALIBRATION_TAB" "$(id computer_A)")"
    expect "etalonnage, profil qualite : saisie sur un materiel de B refusee" 403 \
      "$(code -d "itemtype=Computer&items_id=$(id computer_B)&save_plan=1&_glpi_csrf_token=$(csrf)" \
        "$CALIBRATION_FORM")"
    expect "etalonnage, profil qualite : type de materiel inconnu refuse" 403 \
      "$(code -d "itemtype=User&items_id=2&save_plan=1&_glpi_csrf_token=$(csrf)" "$CALIBRATION_FORM")"
    plan_a="itemtype=Computer&items_id=$(id computer_A)&save_plan=1&periodicity_months=12&alert_days=30"
    expect "etalonnage, profil qualite : plan de A enregistre" 302 \
      "$(code -d "$plan_a&_glpi_csrf_token=$(csrf)" "$CALIBRATION_FORM")"

    expect "etalonnage, sans norme : connexion" 0 "$(section_only_login iso-etalonnage-sans-norme; echo $?)"
    expect "etalonnage, sans norme : liste refusee" 403 "$(code "$CALIBRATION_LIST")"
    contains "etalonnage, sans norme : pas d'onglet" "grc-calibration-tab" non \
      "$(tab Computer "$CALIBRATION_TAB" "$(id computer_A)")"
    expect "etalonnage, sans norme : saisie refusee" 403 \
      "$(code -d "itemtype=Computer&items_id=$(id computer_A)&save_plan=1&_glpi_csrf_token=$(csrf)" \
        "$CALIBRATION_FORM")"

    expect "etalonnage, sans rubrique : connexion" 0 "$(section_only_login iso-etalonnage-sans-rubrique; echo $?)"
    expect "etalonnage, sans rubrique : liste refusee" 403 "$(code "$CALIBRATION_LIST")"
    contains "etalonnage, sans rubrique : pas d'onglet" "grc-calibration-tab" non \
      "$(tab Computer "$CALIBRATION_TAB" "$(id computer_A)")"

    rm -f "$JAR"
    JAR=$calibration_admin_jar
    expect "etalonnage : normes actives SMSI et RGPD remises" 302 "$(calibration_standards iso27001 gdpr)"
    ;;
esac
