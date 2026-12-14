# shellcheck shell=bash
# Issue #1481 : droit de la rubrique « Organisation du SMSI ». Profil « organisation seule »
# (iso-organisation, entite A) : contexte, responsabilites, delegations, contacts officiels et
# obligations, sans le reste du plugin. Les pages qui demandent un referentiel actif ou un module
# suivent organisation_rights_pages (setup.d/1481-droits-organisation.php).
# Joue pendant le passage du lecteur, avec sa propre session (autre fichier de cookies).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

if [ "$ROLE" = reader ]; then
  organisation_reader_jar=$JAR
  JAR=$(mktemp)
  expect "profil organisation seule : connexion" 0 "$(section_only_login iso-organisation; echo $?)"

  for p in contextitem.php responsibilityactivity.php delegation.php officialcontact.php \
    complianceobligation.php "section.php?section=ismsorganisation"; do
    expect "profil organisation seule : front/$p" 200 "$(code "$P/$p")"
  done
  for p in control.php risk.php audit.php policy.php assetsecurity.php config.php \
    "section.php?section=control"; do
    expect "profil organisation seule : front/$p refusee" 403 "$(code "$P/$p")"
  done
  section_only_menu_pages "profil organisation seule" organisation_rights_pages "$P/contextitem.php"

  expect "profil organisation seule : creer un element de contexte" 403 \
    "$(code -d "add=1&name=Contexte%20securite&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$P/contextitem.form.php")"
  expect "profil organisation seule : modifier une mesure" 403 \
    "$(code -d "update=1&id=$(id control)&justification=Securite&_glpi_csrf_token=$(csrf)" "$P/control.form.php")"

  rm -f "$JAR"
  JAR=$organisation_reader_jar
fi
