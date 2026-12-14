# shellcheck shell=bash
# Issue #1481 : droit de la rubrique « Mesures de securite (SoA) ». Profil « mesures seules »
# (iso-mesures, entite A) : lecture des mesures, de la SoA, des tests et blocages, des derogations,
# des preuves des mesures et du registre DORA, aucun autre droit du plugin.
# - les pages des mesures s'ouvrent, celles des autres rubriques sont refusees (403) ;
# - chaque page des rubriques de menu suit control_rights_pages (setup.d/1481-droits-mesures.php) ;
# - aucune ecriture en lecture seule.
# Joue pendant le passage du lecteur, avec sa propre session (autre fichier de cookies).
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

if [ "$ROLE" = reader ]; then
  controls_reader_jar=$JAR
  JAR=$(mktemp)
  expect "profil mesures seules : connexion" 0 "$(section_only_login iso-mesures; echo $?)"

  # Derogations (rubrique Risques) et preuves des mesures (rubrique Audits) : la page d'accueil de
  # ces rubriques s'ouvre avec ces seuls ecrans ; leurs registres restent refuses.
  for p in control.php "control.form.php?id=$(id control)" controltest.php controlblocker.php soascoping.php \
    waiver.php evidence.php coveragerule.php "section.php?section=control" "section.php?section=audit" \
    "section.php?section=risk"; do
    expect "profil mesures seules : front/$p" 200 "$(code "$P/$p")"
  done
  for p in risk.php audit.php policy.php nonconformity.php training.php config.php \
    "audit.form.php?id=$(id audit)" "section.php?section=policy" \
    "section.php?section=improvement"; do
    expect "profil mesures seules : front/$p refusee" 403 "$(code "$P/$p")"
  done
  section_only_menu_pages "profil mesures seules" control_rights_pages "$P/control.php"
  risk_hub=$(body "$P/section.php?section=risk")
  contains "profil mesures seules : accueil Risques, derogations" "waiver.php" oui "$risk_hub"
  contains "profil mesures seules : accueil Risques, sans le registre" "front/risk.php\"" non "$risk_hub"

  expect "profil mesures seules : modifier une mesure" 403 \
    "$(code -d "update=1&id=$(id control)&justification=Securite&_glpi_csrf_token=$(csrf)" "$P/control.form.php")"
  expect "profil mesures seules : creer une derogation" 403 \
    "$(code -d "add=1&name=Derogation%20securite&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$P/waiver.form.php")"
  expect "profil mesures seules : creer une regle de couverture" 403 \
    "$(code -d "add=1&name=Regle%20securite&_glpi_csrf_token=$(csrf)" "$P/coveragerule.form.php")"
  expect "profil mesures seules : creer un audit" 403 \
    "$(code -d "add=1&title=Audit%20securite&entities_id=$(id a)&_glpi_csrf_token=$(csrf)" "$P/audit.form.php")"

  rm -f "$JAR"
  JAR=$controls_reader_jar
fi
