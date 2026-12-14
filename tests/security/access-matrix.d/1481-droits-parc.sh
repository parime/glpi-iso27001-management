# shellcheck shell=bash
# Issue #1481 : droit de la rubrique « Securite du parc ». Profil « parc seul » (iso-parc, entite
# A) : pages de la rubrique sans le reste du plugin. Les pages qui demandent aussi la lecture des
# ordinateurs ou des applications, ou le registre sensible, suivent park_rights_pages
# (setup.d/1481-droits-parc.php), calcule avec les droits reels du profil.
# Joue pendant le passage du lecteur, avec sa propre session (autre fichier de cookies).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

if [ "$ROLE" = reader ]; then
  park_reader_jar=$JAR
  JAR=$(mktemp)
  expect "profil parc seul : connexion" 0 "$(section_only_login iso-parc; echo $?)"

  # La rubrique n'a pas de page section.php : assetsecurity.php est sa page d'accueil.
  expect "profil parc seul : front/assetsecurity.php" 200 "$(code "$P/assetsecurity.php")"
  for p in parkvulnerability.php control.php risk.php audit.php accessreview.php config.php \
    "section.php?section=control"; do
    expect "profil parc seul : front/$p refusee" 403 "$(code "$P/$p")"
  done
  section_only_menu_pages "profil parc seul" park_rights_pages "$P/assetsecurity.php"

  expect "profil parc seul : creer un produit" 403 \
    "$(code -d "add=1&name=Produit%20securite&_glpi_csrf_token=$(csrf)" "$P/canonicalproduct.form.php")"
  expect "profil parc seul : modifier une mesure" 403 \
    "$(code -d "update=1&id=$(id control)&justification=Securite&_glpi_csrf_token=$(csrf)" "$P/control.form.php")"

  rm -f "$JAR"
  JAR=$park_reader_jar
fi
