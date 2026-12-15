# shellcheck shell=bash
# Issue #1600 : droit des modeles de messages de crise. Profil « modeles de crise seuls »
# (iso-modeles-crise, entite A) : la bibliotheque des modeles, sans le reste du plugin ni les
# reglages. Jeu de donnees : setup.d/1600-modeles-crise.php (crisis_templates_rights_pages).
# Joue pendant le passage du lecteur, avec sa propre session (autre fichier de cookies).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

if [ "$ROLE" = reader ]; then
  crisis_reader_jar=$JAR
  JAR=$(mktemp)
  expect "profil modeles de crise seuls : connexion" 0 "$(section_only_login iso-modeles-crise; echo $?)"

  expect "profil modeles de crise seuls : front/crisismessagetemplate.php" 200 "$(code "$P/crisismessagetemplate.php")"
  for p in crisisscenario.php businessprocess.php config.php control.php risk.php; do
    expect "profil modeles de crise seuls : front/$p refusee" 403 "$(code "$P/$p")"
  done
  section_only_menu_pages "profil modeles de crise seuls" crisis_templates_rights_pages "$P/crisismessagetemplate.php"

  expect "profil modeles de crise seuls : creer un modele (lecture seule)" 403 \
    "$(code -d "add=1&name=Modele&_glpi_csrf_token=$(csrf)" "$P/crisismessagetemplate.form.php")"

  rm -f "$JAR"
  JAR=$crisis_reader_jar
fi
