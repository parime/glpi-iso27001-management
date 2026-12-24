# shellcheck shell=bash
# Issue #1812 : rubrique « Energie (ISO 50001) » : usages energetiques, indicateurs de performance
# energetique, plans d'action energie, releves de consommation (listes, fiches et import CSV) et page
# des exigences d'ISO 50001.
# - ISO 50001 inactive (jeu de donnees) : pages refusees a tous, super-admin compris ;
# - le super-admin active ISO 50001 : pages ouvertes, envoi sans jeton refuse ; puis trois profils
#   (comptes du fragment setup.d/1812-energie.php) : iso-energie (rubrique + norme, entite A) voit A
#   et pas B, ne modifie ni ne supprime B ; iso-energie-sans-norme et iso-energie-sans-rubrique : refus.
# Les normes du jeu de donnees (SMSI et RGPD) sont remises a la fin.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

energy_standards_1812() {
  local data s
  data="update_active_standards=1&_glpi_csrf_token=$(csrf)"
  for s in "$@"; do data="$data&active_standards%5B%5D=$s"; done
  code -d "$data" "$P/config.php"
}

# Chemins ecrits en entier depuis la racine du plugin (front/...), lus par le controle de couverture.
ENERGY_ROOT="$BASE/plugins/grcmanager"
ENERGY_REQ="$ENERGY_ROOT/front/iso50001requirement.php"
ENERGY_IMPORT="$ENERGY_ROOT/front/energyconsumption.import.php"
# Pages de la rubrique : « liste fiche cle-du-jeu marqueur-des-compteurs ».
ENERGY_PAGES_1812="front/energyuse.php front/energyuse.form.php energy_use grc-energy-uses
front/energyindicator.php front/energyindicator.form.php energy_indicator grc-energy-indicators
front/energyaction.php front/energyaction.form.php energy_action grc-energy-actions
front/energyconsumption.php front/energyconsumption.form.php energy_consumption grc-energy-readings"

energy_refused_1812() {
  local list form key marker
  while read -r list form key marker; do
    list="$ENERGY_ROOT/$list"
    form="$ENERGY_ROOT/$form"
    expect "energie, $1 : liste ${list##*/} refusee" 403 "$(code "$list")"
    expect "energie, $1 : fiche ${form##*/} refusee" 403 "$(code "$form?id=$(id "${key}_A")")"
  done <<< "$ENERGY_PAGES_1812"
  expect "energie, $1 : exigences refusees" 403 "$(code "$ENERGY_REQ")"
  expect "energie, $1 : import des releves refuse" 403 "$(code "$ENERGY_IMPORT")"
}

case $ROLE in
  none|reader|limited|general)
    energy_refused_1812 "$ROLE (ISO 50001 inactive)"
    ;;
  admin)
    energy_refused_1812 "super-admin (ISO 50001 inactive)"

    expect "energie : normes actives SMSI, ISO 50001 et RGPD" 302 "$(energy_standards_1812 iso27001 iso50001 gdpr)"
    while read -r list form key marker; do
      list="$ENERGY_ROOT/$list"
      form="$ENERGY_ROOT/$form"
      expect "energie : liste ${list##*/}, super-admin" 200 "$(code "$list")"
      contains "energie : compteurs ${list##*/}, super-admin" "$marker" oui "$(body "$list")"
      expect "energie : nouvelle fiche ${form##*/}, super-admin" 200 "$(code "$form")"
      expect "energie : fiche ${form##*/} de A, super-admin" 200 "$(code "$form?id=$(id "${key}_A")")"
      expect "energie : envoi sans jeton refuse (${form##*/})" 403 "$(code -d "name=X&add=1" "$form")"
    done <<< "$ENERGY_PAGES_1812"
    expect "energie : exigences, super-admin" 200 "$(code "$ENERGY_REQ")"
    contains "energie : exigences, rappel de la directive" "eur-lex.europa.eu/eli/dir/2023/1791" oui \
      "$(body "$ENERGY_REQ")"
    expect "energie : import des releves, super-admin" 200 "$(code "$ENERGY_IMPORT")"
    expect "energie : import sans jeton refuse" 403 "$(code -d "import=1&simulate=1" "$ENERGY_IMPORT")"
    energy_admin_jar=$JAR
    JAR=$(mktemp)

    expect "energie, profil energie : connexion" 0 "$(section_only_login iso-energie; echo $?)"
    list=$(body "$P/energyuse.php")
    contains "energie, profil energie : usage de A" "Usage energetique A" oui "$list"
    contains "energie, profil energie : pas d'usage de B" "Usage energetique B" non "$list"
    list=$(body "$P/energyindicator.php")
    contains "energie, profil energie : indicateur de A" "Indicateur energetique A" oui "$list"
    contains "energie, profil energie : pas d'indicateur de B" "Indicateur energetique B" non "$list"
    expect "energie, profil energie : exigences" 200 "$(code "$ENERGY_REQ")"
    expect "energie, profil energie : import des releves" 200 "$(code "$ENERGY_IMPORT")"
    list=$(body "$P/energyconsumption.php")
    contains "energie, profil energie : releve de A" "Releve energie A" oui "$list"
    contains "energie, profil energie : pas de releve de B" "Releve energie B" non "$list"
    while read -r list form key marker; do
      list="$ENERGY_ROOT/$list"
      form="$ENERGY_ROOT/$form"
      expect "energie, profil energie : liste ${list##*/}" 200 "$(code "$list")"
      expect "energie, profil energie : fiche ${form##*/} de A" 200 "$(code "$form?id=$(id "${key}_A")")"
      expect "energie, profil energie : fiche ${form##*/} de B refusee" 403 "$(code "$form?id=$(id "${key}_B")")"
      expect "energie, profil energie : modification ${form##*/} de B refusee" 403 \
        "$(code -d "id=$(id "${key}_B")&name=X&update=1&_glpi_csrf_token=$(csrf)" "$form")"
      expect "energie, profil energie : suppression ${form##*/} de B refusee" 403 \
        "$(code -d "id=$(id "${key}_B")&purge=1&_glpi_csrf_token=$(csrf)" "$form")"
    done <<< "$ENERGY_PAGES_1812"

    expect "energie, sans norme : connexion" 0 "$(section_only_login iso-energie-sans-norme; echo $?)"
    energy_refused_1812 "sans norme"

    expect "energie, sans rubrique : connexion" 0 "$(section_only_login iso-energie-sans-rubrique; echo $?)"
    energy_refused_1812 "sans rubrique"

    rm -f "$JAR"
    JAR=$energy_admin_jar
    expect "energie : normes actives SMSI et RGPD remises" 302 "$(energy_standards_1812 iso27001 gdpr)"
    ;;
esac
