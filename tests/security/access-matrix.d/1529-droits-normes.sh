# shellcheck shell=bash
# Issue #1529 : droit de norme. Profil « mesures sans SMSI » (iso-mesures-sans-smsi, entite A) :
# lecture de la rubrique des mesures, sans l'acces a la norme ISO 27001.
# - les mesures s'ouvrent (rubrique) ;
# - la Declaration d'applicabilite (cadrage, approbations), propre au SMSI, est refusee (403).
# Joue pendant le passage du lecteur, avec sa propre session (autre fichier de cookies).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

if [ "$ROLE" = reader ]; then
  standards_reader_jar=$JAR
  JAR=$(mktemp)
  expect "profil mesures sans SMSI : connexion" 0 "$(section_only_login iso-mesures-sans-smsi; echo $?)"
  expect "profil mesures sans SMSI : front/control.php" 200 "$(code "$P/control.php")"
  for p in soascoping.php soaapproval.php; do
    expect "profil mesures sans SMSI : front/$p refusee" 403 "$(code "$P/$p")"
  done
  rm -f "$JAR"
  JAR=$standards_reader_jar
fi
