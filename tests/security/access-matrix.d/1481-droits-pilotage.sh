# shellcheck shell=bash
# Issue #1481 : droit de la rubrique « Pilotage » et tableau de bord ouvert a toute rubrique.
# Profil « pilotage seul » (iso-pilotage, entite A) : pages du pilotage, et sur le tableau de bord
# les seules cartes du pilotage. Profil « reglementations seules » (iso-reglementations) : la page
# du tableau de bord s'ouvre et explique qu'aucune carte n'est permise, jamais une page vide.
# Joue pendant le passage du lecteur, avec sa propre session (autre fichier de cookies).
# shellcheck source=../section-only-profile.sh
. "$(dirname "${BASH_SOURCE[0]}")/../section-only-profile.sh"

pilotage_card() { # identifiant de la carte du tableau de bord ISMS
  body "$BASE/ajax/dashboard.php?action=get_card&dashboard=grcmanager-isms-overview&card_id=$1&args%5Bwidgettype%5D=bigNumber&args%5Bgridstack_id%5D=matrice1481&args%5Bforce%5D=1"
}

if [ "$ROLE" = reader ]; then
  pilotage_reader_jar=$JAR
  JAR=$(mktemp)
  expect "profil pilotage seul : connexion" 0 "$(section_only_login iso-pilotage; echo $?)"

  for p in maturity.php consistencycheck.php certificationreadiness.php complianceevent.php dashboard.php; do
    expect "profil pilotage seul : front/$p" 200 "$(code "$P/$p")"
  done
  for p in control.php risk.php audit.php contextitem.php config.php "section.php?section=control"; do
    expect "profil pilotage seul : front/$p refusee" 403 "$(code "$P/$p")"
  done
  section_only_menu_pages "profil pilotage seul" pilotage_rights_pages "$P/maturity.php"

  contains "profil pilotage seul : carte des ecarts de coherence" "big-number" oui \
    "$(pilotage_card grcmanager_isms_consistency_gaps)"
  for c in grcmanager_open_risks grcmanager_soa_reviewed grcmanager_training_completion_rate \
    grcmanager_obligations_non_compliant; do
    contains "profil pilotage seul : carte $c absente" "big-number" non "$(pilotage_card "$c")"
  done
  contains "profil pilotage seul : grille du tableau de bord" 'data-grc-dashboard="no-cards"' non \
    "$(body "$P/dashboard.php")"

  rm -f "$JAR"
  JAR=$(mktemp)
  expect "profil reglementations seules : connexion" 0 "$(section_only_login iso-reglementations; echo $?)"
  dashboard_page=$(body "$P/dashboard.php")
  expect "profil reglementations seules : front/dashboard.php" 200 "$(code "$P/dashboard.php")"
  contains "profil reglementations seules : message sans carte" 'data-grc-dashboard="no-cards"' oui \
    "$dashboard_page"

  rm -f "$JAR"
  JAR=$pilotage_reader_jar
fi
