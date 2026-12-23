# shellcheck shell=bash
# Issue #1506 (lot 3) : indicateurs environnementaux (ISO 14001, 6.2 et 9.1.1), pages
# front/environmentalindicator.php (liste et compteurs) et front/environmentalindicator.form.php.
# Charge apres 1506-aspects-environnementaux.sh, dont il reprend env_standards_1506 et les comptes :
# - ISO 14001 inactive : liste et fiche refusees a tous, super-admin compris ;
# - le super-admin active ISO 14001 : liste, fiche ; puis iso-env (entite A) :
#   liste de A seulement, fiche de A, pas celle de B ; iso-env-sans-norme et iso-env-sans-rubrique :
#   refus. Les normes du jeu de donnees (SMSI et RGPD) sont remises a la fin.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

IND_LIST="$BASE/plugins/grcmanager/front/environmentalindicator.php"
IND_FORM="$BASE/plugins/grcmanager/front/environmentalindicator.form.php"

ind_refused_1506() {
  expect "indicateurs environnementaux, $1 : liste refusee" 403 "$(code "$IND_LIST")"
  expect "indicateurs environnementaux, $1 : fiche refusee" 403 \
    "$(code "$IND_FORM?id=$(id environmental_indicator_A)")"
}

case $ROLE in
  none|reader|limited|general)
    ind_refused_1506 "$ROLE (ISO 14001 inactive)"
    ;;
  admin)
    ind_refused_1506 "super-admin (ISO 14001 inactive)"

    expect "indicateurs environnementaux : normes actives SMSI, ISO 14001 et RGPD" 302 \
      "$(env_standards_1506 iso27001 iso14001 gdpr)"
    expect "indicateurs environnementaux : liste, super-admin" 200 "$(code "$IND_LIST")"
    contains "indicateurs environnementaux : indicateurs, super-admin" "grc-environmental-indicators" oui \
      "$(body "$IND_LIST")"
    expect "indicateurs environnementaux : nouvelle fiche, super-admin" 200 "$(code "$IND_FORM")"
    expect "indicateurs environnementaux : fiche de A, super-admin" 200 \
      "$(code "$IND_FORM?id=$(id environmental_indicator_A)")"
    expect "indicateurs environnementaux : envoi sans jeton refuse" 403 \
      "$(code -d "name=X&add=1" "$IND_FORM")"
    ind_admin_jar=$JAR
    JAR=$(mktemp)

    expect "indicateurs environnementaux, profil env : connexion" 0 "$(section_only_login iso-env; echo $?)"
    list=$(body "$IND_LIST")
    expect "indicateurs environnementaux, profil env : liste" 200 "$(code "$IND_LIST")"
    contains "indicateurs environnementaux, profil env : indicateur de A" "Indicateur environnemental A" oui "$list"
    contains "indicateurs environnementaux, profil env : pas de indicateur de B" "Indicateur environnemental B" non \
      "$list"
    expect "indicateurs environnementaux, profil env : fiche de A" 200 \
      "$(code "$IND_FORM?id=$(id environmental_indicator_A)")"
    expect "indicateurs environnementaux, profil env : fiche de B refusee" 403 \
      "$(code "$IND_FORM?id=$(id environmental_indicator_B)")"
    expect "indicateurs environnementaux, profil env : modification de B refusee" 403 \
      "$(code -d "id=$(id environmental_indicator_B)&name=X&update=1&_glpi_csrf_token=$(csrf)" "$IND_FORM")"
    expect "indicateurs environnementaux, profil env : suppression de B refusee" 403 \
      "$(code -d "id=$(id environmental_indicator_B)&purge=1&_glpi_csrf_token=$(csrf)" "$IND_FORM")"

    expect "indicateurs environnementaux, sans norme : connexion" 0 \
      "$(section_only_login iso-env-sans-norme; echo $?)"
    ind_refused_1506 "sans norme"

    expect "indicateurs environnementaux, sans rubrique : connexion" 0 \
      "$(section_only_login iso-env-sans-rubrique; echo $?)"
    ind_refused_1506 "sans rubrique"

    rm -f "$JAR"
    JAR=$ind_admin_jar
    expect "indicateurs environnementaux : normes actives SMSI et RGPD remises" 302 \
      "$(env_standards_1506 iso27001 gdpr)"
    ;;
esac
