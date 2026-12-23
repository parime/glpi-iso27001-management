# shellcheck shell=bash
# Issue #958 : carte du tableau de bord « actifs critiques avec une sauvegarde recente » : lien vers
# la page de couverture des sauvegardes pour le lecteur, videe sans droit.
# Fragment charge par tests/security/access-matrix.sh (memes fonctions et variables).
backup_card() {
  body "$BASE/ajax/dashboard.php?action=get_card&dashboard=grcmanager-isms-overview&card_id=grcmanager_backup_critical_recent&args%5Bwidgettype%5D=bigNumber&args%5Bgridstack_id%5D=matrice&args%5Bforce%5D=1"
}
case $ROLE in
  reader)
    contains "carte actifs critiques sauvegardes : lien vers la page" "backupcoverage.php" oui "$(backup_card)"
    ;;
  none)
    contains "carte actifs critiques sauvegardes : videe sans droit" "backupcoverage.php" non "$(backup_card)"
    ;;
esac
