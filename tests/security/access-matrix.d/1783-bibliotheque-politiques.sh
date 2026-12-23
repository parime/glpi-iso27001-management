# shellcheck shell=bash
# Issue #1783 : bibliotheque « Mes politiques » (front/policylibrary.php, onglet des preferences). Une
# session suffit ; chacun ne voit, ne trouve et n'ouvre que les politiques recues par la campagne en
# cours, dans leur version approuvee en vigueur (setup.d/1783-bibliotheque-politiques.php) :
# - iso-sans-droit : « Politique brouillon securite » (texte approuve 1.0, jamais le brouillon), ni la
#   politique de direction (autre public), ni la politique retiree ;
# - glpi (super-admin) : la politique de direction, jamais la politique retiree ; le droit de gestion
#   n'ouvre pas la bibliotheque d'un autre (la fiche de la politique reste le chemin du gestionnaire).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
LIB="$P/policylibrary.php"
expect "bibliotheque : page ouverte avec une session" 200 "$(code "$LIB")"
expect "bibliotheque : politique retiree refusee" 403 "$(code "$LIB?id=$(id library_retired_policy)")"
expect "bibliotheque : politique inexistante refusee" 403 "$(code "$LIB?id=999999999")"
expect "bibliotheque : identifiant en tableau refuse" 403 "$(code "$LIB?id%5B%5D=$(id draft_policy)")"
lib_all=$(curl -s -c "$JAR" -b "$JAR" "$LIB")
contains "bibliotheque : politique retiree absente" "Politique retiree securite" non "$lib_all"
contains "bibliotheque : recherche de la politique retiree par son code" "Politique retiree securite" non \
  "$(curl -s -c "$JAR" -b "$JAR" "$LIB?q=POL-RET-1783")"
case $ROLE in
  none)
    contains "bibliotheque sans droit : politique recue listee" "Politique brouillon securite" oui "$lib_all"
    contains "bibliotheque sans droit : politique d'un autre public absente" "Politique direction securite" non \
      "$lib_all"
    contains "bibliotheque sans droit : recherche par code" "Politique brouillon securite" oui \
      "$(curl -s -c "$JAR" -b "$JAR" "$LIB?q=pol-sec-1783")"
    contains "bibliotheque sans droit : recherche d'une politique d'un autre public" "Politique direction securite" \
      non "$(curl -s -c "$JAR" -b "$JAR" "$LIB?q=direction")"
    entry=$(curl -s -c "$JAR" -b "$JAR" "$LIB?id=$(id draft_policy)")
    contains "bibliotheque sans droit : texte approuve" "Texte1555 approuve" oui "$entry"
    contains "bibliotheque sans droit : brouillon cache" "Brouillon1555 confidentiel" non "$entry"
    expect "bibliotheque sans droit : politique d'un autre public refusee" 403 \
      "$(code "$LIB?id=$(id library_direction_policy)")"
    contains "onglet Mes politiques sans droit : politique recue" "Politique brouillon securite" oui \
      "$(tab Preference 'GlpiPlugin%5CGrcmanager%5CPolicyLibrary$1' 2)"
    contains "onglet Mes politiques sans droit : autre public absent" "Politique direction securite" non \
      "$(tab Preference 'GlpiPlugin%5CGrcmanager%5CPolicyLibrary$1' 2)"
    ;;
  reader|limited)
    expect "bibliotheque : politique d'un autre public refusee" 403 "$(code "$LIB?id=$(id library_direction_policy)")"
    expect "bibliotheque : politique recue par un autre refusee" 403 "$(code "$LIB?id=$(id draft_policy)")"
    ;;
  admin)
    contains "bibliotheque super-admin : politique recue" "Texte1783 direction" oui \
      "$(curl -s -c "$JAR" -b "$JAR" "$LIB?id=$(id library_direction_policy)")"
    expect "bibliotheque super-admin : politique recue par un autre refusee" 403 \
      "$(code "$LIB?id=$(id draft_policy)")"
    ;;
esac
