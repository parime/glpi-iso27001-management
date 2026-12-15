# shellcheck shell=bash
# Issue #1481 : droit de la rubrique « Reglementations ». Profil « reglementations seules »
# (iso-reglementations, entite A) : page des referentiels, evaluation des autres referentiels,
# registres nationaux de NIS2 et referentiels personnalises, sans la SoA ni le reste du plugin.
# Pages des rubriques de menu : regulation_rights_pages (setup.d/1481-droits-reglementations.php).
# Joue pendant le passage du lecteur, avec sa propre session (autre fichier de cookies).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

if [ "$ROLE" = reader ]; then
  regulations_reader_jar=$JAR
  JAR=$(mktemp)
  expect "profil reglementations seules : connexion" 0 "$(section_only_login iso-reglementations; echo $?)"

  for p in referentiels.php frameworkassessment.php "section.php?section=regulation"; do
    expect "profil reglementations seules : front/$p" 200 "$(code "$P/$p")"
  done
  for p in control.php "control.form.php?id=$(id control)" soascoping.php waiver.php risk.php audit.php \
    policy.php config.php "section.php?section=control"; do
    expect "profil reglementations seules : front/$p refusee" 403 "$(code "$P/$p")"
  done
  section_only_menu_pages "profil reglementations seules" regulation_rights_pages "$P/referentiels.php"

  expect "profil reglementations seules : creer un audit" 403 \
    "$(code -d "add=1&title=Audit%20securite&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$P/audit.form.php")"
  expect "profil reglementations seules : modifier une mesure" 403 \
    "$(code -d "update=1&id=$(id control)&justification=Securite&_glpi_csrf_token=$(csrf)" "$P/control.form.php")"

  rm -f "$JAR"
  JAR=$regulations_reader_jar
fi
