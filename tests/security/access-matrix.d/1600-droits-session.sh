# shellcheck shell=bash
# Issue #1600 : un profil sans le droit de GLPI « Tous les tableaux de bord » (dashboard) ouvre la
# page du tableau de bord du plugin avec un message qui dit pourquoi les cartes manquent. Profil
# « audits seuls » (iso-audits, setup.d/1481-droits-audits.php), cree sans ce droit.
# Joue pendant le passage du lecteur, avec sa propre session (autre fichier de cookies).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

if [ "$ROLE" = reader ]; then
  session_reader_jar=$JAR
  JAR=$(mktemp)
  expect "profil audits seuls (sans droit dashboard) : connexion" 0 "$(section_only_login iso-audits; echo $?)"
  no_right_page=$(body "$P/dashboard.php")
  contains "profil audits seuls : tableau de bord, message du droit de GLPI manquant" \
    'data-grc-dashboard="no-glpi-right"' oui "$no_right_page"
  contains "profil audits seuls : tableau de bord, pas de message indisponible" \
    'ti-dashboard-off' non "$no_right_page"
  rm -f "$JAR"
  JAR=$session_reader_jar
fi
