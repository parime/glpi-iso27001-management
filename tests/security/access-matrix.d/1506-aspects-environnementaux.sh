# shellcheck shell=bash
# Issue #1506 (lot 1) : aspects et impacts environnementaux (ISO 14001, 6.1.2), pages
# front/environmentalaspect.php (liste et indicateurs) et front/environmentalaspect.form.php (fiche).
# - ISO 14001 inactive (jeu de donnees) : liste et fiche refusees a tous, super-admin compris ;
# - le super-admin active ISO 14001 : liste, liste filtree, fiche ; puis trois profils ouvrent leur
#   session (comptes du fragment setup.d/1506-aspects-environnementaux.php) :
#   iso-env (rubrique Environnement + ISO 14001, entite A) : liste de A seulement, fiche de A, pas
#   celle de B ; iso-env-sans-norme et iso-env-sans-rubrique : refus.
# Les normes du jeu de donnees (SMSI et RGPD) sont remises a la fin.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

ENV_LIST="$BASE/plugins/grcmanager/front/environmentalaspect.php"
ENV_FORM="$BASE/plugins/grcmanager/front/environmentalaspect.form.php"
ENV_SIGNIFICANT="criteria%5B0%5D%5Bfield%5D=3&criteria%5B0%5D%5Bsearchtype%5D=equals&criteria%5B0%5D%5Bvalue%5D=1"

env_standards_1506() {
  local data="update_active_standards=1&_glpi_csrf_token=$(csrf)" s
  for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
  code -d "$data" "$P/config.php"
}

env_refused_1506() {
  expect "aspects environnementaux, $1 : liste refusee" 403 "$(code "$ENV_LIST")"
  expect "aspects environnementaux, $1 : fiche refusee" 403 "$(code "$ENV_FORM?id=$(id environmental_aspect_A)")"
}

case $ROLE in
  none|reader|limited|general)
    env_refused_1506 "$ROLE (ISO 14001 inactive)"
    ;;
  admin)
    env_refused_1506 "super-admin (ISO 14001 inactive)"

    expect "aspects environnementaux : normes actives SMSI, ISO 14001 et RGPD" 302 \
      "$(env_standards_1506 iso27001 iso14001 gdpr)"
    expect "aspects environnementaux : liste, super-admin" 200 "$(code "$ENV_LIST")"
    expect "aspects environnementaux : liste des significatifs, super-admin" 200 "$(code "$ENV_LIST?$ENV_SIGNIFICANT")"
    contains "aspects environnementaux : indicateurs, super-admin" "grc-environmental-aspects" oui "$(body "$ENV_LIST")"
    expect "aspects environnementaux : nouvelle fiche, super-admin" 200 "$(code "$ENV_FORM")"
    expect "aspects environnementaux : fiche de A, super-admin" 200 \
      "$(code "$ENV_FORM?id=$(id environmental_aspect_A)")"
    expect "aspects environnementaux : envoi sans jeton refuse" 403 \
      "$(code -d "name=X&activity=Y&add=1" "$ENV_FORM")"
    env_admin_jar=$JAR
    JAR=$(mktemp)

    expect "aspects environnementaux, profil env : connexion" 0 "$(section_only_login iso-env; echo $?)"
    list=$(body "$ENV_LIST")
    expect "aspects environnementaux, profil env : liste" 200 "$(code "$ENV_LIST")"
    contains "aspects environnementaux, profil env : aspect de A" "Aspect environnemental A" oui "$list"
    contains "aspects environnementaux, profil env : pas d'aspect de B" "Aspect environnemental B" non "$list"
    expect "aspects environnementaux, profil env : fiche de A" 200 \
      "$(code "$ENV_FORM?id=$(id environmental_aspect_A)")"
    expect "aspects environnementaux, profil env : fiche de B refusee" 403 \
      "$(code "$ENV_FORM?id=$(id environmental_aspect_B)")"
    expect "aspects environnementaux, profil env : modification de B refusee" 403 \
      "$(code -d "id=$(id environmental_aspect_B)&name=X&update=1&_glpi_csrf_token=$(csrf)" "$ENV_FORM")"
    expect "aspects environnementaux, profil env : suppression de B refusee" 403 \
      "$(code -d "id=$(id environmental_aspect_B)&purge=1&_glpi_csrf_token=$(csrf)" "$ENV_FORM")"

    expect "aspects environnementaux, sans norme : connexion" 0 \
      "$(section_only_login iso-env-sans-norme; echo $?)"
    env_refused_1506 "sans norme"

    expect "aspects environnementaux, sans rubrique : connexion" 0 \
      "$(section_only_login iso-env-sans-rubrique; echo $?)"
    env_refused_1506 "sans rubrique"

    rm -f "$JAR"
    JAR=$env_admin_jar
    expect "aspects environnementaux : normes actives SMSI et RGPD remises" 302 "$(env_standards_1506 iso27001 gdpr)"
    ;;
esac
