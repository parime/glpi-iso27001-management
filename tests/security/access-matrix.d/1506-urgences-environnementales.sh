# shellcheck shell=bash
# Issue #1506 (lot 2) : situations d'urgence environnementales (ISO 14001, 8.2), pages
# front/environmentalemergency.php (liste et indicateurs) et front/environmentalemergency.form.php.
# Charge apres 1506-aspects-environnementaux.sh, dont il reprend env_standards_1506 et les comptes :
# - ISO 14001 inactive : liste et fiche refusees a tous, super-admin compris ;
# - le super-admin active ISO 14001 : liste, liste des exercices dus, fiche ; puis iso-env (entite A) :
#   liste de A seulement, fiche de A, pas celle de B ; iso-env-sans-norme et iso-env-sans-rubrique :
#   refus. Les normes du jeu de donnees (SMSI et RGPD) sont remises a la fin.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

EMG_LIST="$BASE/plugins/grcmanager/front/environmentalemergency.php"
EMG_FORM="$BASE/plugins/grcmanager/front/environmentalemergency.form.php"

emg_refused_1506() {
  expect "urgences environnementales, $1 : liste refusee" 403 "$(code "$EMG_LIST")"
  expect "urgences environnementales, $1 : fiche refusee" 403 \
    "$(code "$EMG_FORM?id=$(id environmental_emergency_A)")"
}

case $ROLE in
  none|reader|limited|general)
    emg_refused_1506 "$ROLE (ISO 14001 inactive)"
    ;;
  admin)
    emg_refused_1506 "super-admin (ISO 14001 inactive)"

    expect "urgences environnementales : normes actives SMSI, ISO 14001 et RGPD" 302 \
      "$(env_standards_1506 iso27001 iso14001 gdpr)"
    expect "urgences environnementales : liste, super-admin" 200 "$(code "$EMG_LIST")"
    contains "urgences environnementales : indicateurs, super-admin" "grc-environmental-emergencies" oui \
      "$(body "$EMG_LIST")"
    expect "urgences environnementales : nouvelle fiche, super-admin" 200 "$(code "$EMG_FORM")"
    expect "urgences environnementales : fiche de A, super-admin" 200 \
      "$(code "$EMG_FORM?id=$(id environmental_emergency_A)")"
    expect "urgences environnementales : envoi sans jeton refuse" 403 \
      "$(code -d "name=X&add=1" "$EMG_FORM")"
    emg_admin_jar=$JAR
    JAR=$(mktemp)

    expect "urgences environnementales, profil env : connexion" 0 "$(section_only_login iso-env; echo $?)"
    list=$(body "$EMG_LIST")
    expect "urgences environnementales, profil env : liste" 200 "$(code "$EMG_LIST")"
    contains "urgences environnementales, profil env : situation de A" "Urgence environnementale A" oui "$list"
    contains "urgences environnementales, profil env : pas de situation de B" "Urgence environnementale B" non \
      "$list"
    expect "urgences environnementales, profil env : fiche de A" 200 \
      "$(code "$EMG_FORM?id=$(id environmental_emergency_A)")"
    expect "urgences environnementales, profil env : fiche de B refusee" 403 \
      "$(code "$EMG_FORM?id=$(id environmental_emergency_B)")"
    expect "urgences environnementales, profil env : modification de B refusee" 403 \
      "$(code -d "id=$(id environmental_emergency_B)&name=X&update=1&_glpi_csrf_token=$(csrf)" "$EMG_FORM")"
    expect "urgences environnementales, profil env : suppression de B refusee" 403 \
      "$(code -d "id=$(id environmental_emergency_B)&purge=1&_glpi_csrf_token=$(csrf)" "$EMG_FORM")"

    expect "urgences environnementales, sans norme : connexion" 0 \
      "$(section_only_login iso-env-sans-norme; echo $?)"
    emg_refused_1506 "sans norme"

    expect "urgences environnementales, sans rubrique : connexion" 0 \
      "$(section_only_login iso-env-sans-rubrique; echo $?)"
    emg_refused_1506 "sans rubrique"

    rm -f "$JAR"
    JAR=$emg_admin_jar
    expect "urgences environnementales : normes actives SMSI et RGPD remises" 302 \
      "$(env_standards_1506 iso27001 gdpr)"
    ;;
esac
