# shellcheck shell=bash
# Issue #1481 : droit de la rubrique « Acces et comptes ». Profil « acces seuls » (iso-acces,
# entite A) : revues des acces et revues periodiques, sans le reste du plugin. Les pages qui
# demandent aussi la lecture des utilisateurs ou le registre sensible suivent access_rights_pages
# (setup.d/1481-droits-acces.php), calcule avec les droits reels du profil.
# Joue pendant le passage du lecteur, avec sa propre session (autre fichier de cookies).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

if [ "$ROLE" = reader ]; then
  access_reader_jar=$JAR
  JAR=$(mktemp)
  expect "profil acces seuls : connexion" 0 "$(section_only_login iso-acces; echo $?)"

  for p in accessreview.php periodicreview.php "section.php?section=accessreview"; do
    expect "profil acces seuls : front/$p" 200 "$(code "$P/$p")"
  done
  for p in shareaccess.php control.php risk.php audit.php policy.php referentiels.php config.php \
    "section.php?section=control"; do
    expect "profil acces seuls : front/$p refusee" 403 "$(code "$P/$p")"
  done
  section_only_menu_pages "profil acces seuls" access_rights_pages "$P/accessreview.php"

  expect "profil acces seuls : creer une revue des acces" 403 \
    "$(code -d "add=1&name=Revue%20securite&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$P/accessreview.form.php")"
  expect "profil acces seuls : modifier une mesure" 403 \
    "$(code -d "update=1&id=$(id control)&justification=Securite&_glpi_csrf_token=$(csrf)" "$P/control.form.php")"

  rm -f "$JAR"
  JAR=$access_reader_jar
fi
