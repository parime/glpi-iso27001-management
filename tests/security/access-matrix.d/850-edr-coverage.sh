# shellcheck shell=bash
# Issue #850 : couverture EDR du parc ; page en lecture, carte du tableau de bord videe sans droit.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
edr_card() {
  body "$BASE/ajax/dashboard.php?action=get_card&dashboard=grcmanager-isms-overview&card_id=grcmanager_edr_fleet_coverage&args%5Bwidgettype%5D=bigNumber&args%5Bgridstack_id%5D=matrice&args%5Bforce%5D=1"
}
case $ROLE in
  reader)
    contains "couverture EDR : page en lecture" "grc-edr-coverage" oui "$(body "$P/edrcoverage.php")"
    contains "carte couverture EDR : lien vers la page" "edrcoverage.php" oui "$(edr_card)"
    ;;
  none)
    contains "carte couverture EDR : videe sans droit" "edrcoverage.php" non "$(edr_card)"
    ;;
esac
